<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant\Services;

use Illuminate\Support\Collection;
use ModernIndigo\Assistant\Models\FileChange;
use Pterodactyl\Contracts\Files\DeletesFiles;
use Pterodactyl\Contracts\Files\ListsDirectories;
use Pterodactyl\Contracts\Files\ReadsFileContents;
use Pterodactyl\Contracts\Files\WritesFileContents;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * The files of a server for the AI assistant and for Claude: what they may read (secrets hidden), the changes they
 * prepare (nothing is written then), and applying a change or putting the file back, when the person asks. Every
 * read and write goes through the actions of the panel, with the rights of the person.
 */
class AssistantFiles
{
    /** The biggest file read, and how much of it the AI is given. */
    private const int READ_BYTES = 1048576;

    private const int READ_CHARS = 10000;

    /** The biggest file a change may write. */
    private const int WRITE_BYTES = 1048576;

    /** Changes at most in one answer. */
    private const int MAX_CHANGES = 5;

    public function __construct(
        private ReadsFileContents $reader,
        private WritesFileContents $writer,
        private ListsDirectories $lister,
        private DeletesFiles $deleter,
    ) {}

    /**
     * The tools the AI may call (OpenAI format, understood by Groq).
     *
     * @return list<array<string, mixed>>
     */
    public static function tools(): array
    {
        $string = fn (string $description): array => ['type' => 'string', 'description' => $description];

        return [
            ['type' => 'function', 'function' => [
                'name' => 'list_directory',
                'description' => 'Lists the files and folders of a folder of the server.',
                'parameters' => ['type' => 'object', 'properties' => ['path' => $string('Folder, from the root of the server, like "/" or "/plugins".')], 'required' => ['path']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'read_file',
                'description' => 'Reads a text file of the server (configuration, logs, scripts). Secret values are shown as (hidden).',
                'parameters' => ['type' => 'object', 'properties' => ['path' => $string('File, from the root of the server, like "/server.properties".')], 'required' => ['path']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'propose_change',
                'description' => 'Proposes to change an existing text file by replacing exact pieces of it. Nothing is written: the user sees the change and applies it, and can put the file back later. Read the file first. Each "search" must be copied exactly from the file and appear only once in it; keep it short (the lines to change plus a line around if needed). Never include (hidden) values.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'path' => $string('The file to change.'),
                    'summary' => $string('What the change does, in a short sentence in the language of the user.'),
                    'edits' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                        'search' => $string('Exact text of the file to replace.'),
                        'replace' => $string('The new text.'),
                    ], 'required' => ['search', 'replace']]],
                ], 'required' => ['path', 'summary', 'edits']],
            ]],
            ['type' => 'function', 'function' => [
                'name' => 'create_file',
                'description' => 'Proposes to create a new text file that does not exist yet. Nothing is written until the user applies it.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'path' => $string('The new file.'),
                    'summary' => $string('What the file is for, in a short sentence in the language of the user.'),
                    'content' => $string('The whole content of the file.'),
                ], 'required' => ['path', 'summary', 'content']],
            ]],
        ];
    }

    /**
     * Runs a tool asked by an AI. What it gives back is for the AI (in English); the changes prepared are added to
     * $proposed.
     *
     * @param  array<string, mixed>  $arguments
     * @param  list<FileChange>  $proposed
     */
    public function run(Server $server, User $user, string $tool, array $arguments, array &$proposed): string
    {
        try {
            return match ($tool) {
                'list_directory' => $this->listDirectory($server, $user, (string) ($arguments['path'] ?? '/')),
                'read_file' => $this->readFile($server, $user, (string) ($arguments['path'] ?? '')),
                'propose_change' => $this->proposeChange($server, $user, $arguments, $proposed),
                'create_file' => $this->proposeFile($server, $user, $arguments, $proposed),
                default => 'Error: this tool does not exist.',
            };
        } catch (ToolError $error) {
            return 'Error: '.$error->getMessage();
        } catch (Throwable) {
            return 'Error: the server did not answer (it may be offline or the path does not exist).';
        }
    }

    /**
     * A path inside the server: starts with "/", no "..".
     *
     * @throws ToolError
     */
    public function cleanPath(string $path): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', mb_trim($path))) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                throw new ToolError('paths with ".." are not allowed.');
            }
            $parts[] = $part;
        }

        return '/'.implode('/', $parts);
    }

    /**
     * Writes the change in the file, if the file is still as the AI read it.
     *
     * @throws DisplayException
     */
    public function apply(Server $server, User $user, FileChange $change): FileChange
    {
        if ($change->state !== FileChange::PROPOSED) {
            throw Fail::with('change_done');
        }
        $this->allow($user, $server, $change->before === null ? 'file.create' : 'file.update');
        $current = $this->current($server, $change->path);
        if ($change->before === null && $current !== null) {
            throw Fail::with('file_exists_now');
        }
        if ($change->before !== null && $current !== $change->before) {
            throw Fail::with($current === null ? 'file_gone' : 'file_changed');
        }

        $this->writer->write($server, $change->path, $change->after);
        $change->forceFill(['state' => FileChange::APPLIED, 'applied_at' => now()])->save();
        Activity::event('server:file.write')->subject($server)->property('file', $change->path)->property('by', 'assistant')->log();

        return $change;
    }

    /**
     * Puts the file back as it was before the change (deletes it if the change created it). $force: even if the file
     * was changed again since.
     *
     * @throws DisplayException|ChangedSinceException
     */
    public function revert(Server $server, User $user, FileChange $change, bool $force): FileChange
    {
        if ($change->state !== FileChange::APPLIED) {
            throw Fail::with('change_not_applied');
        }
        $this->allow($user, $server, $change->before === null ? 'file.delete' : 'file.update');
        $current = $this->current($server, $change->path);
        if (! $force && $current !== $change->after) {
            throw new ChangedSinceException;
        }

        if ($change->before === null) {
            if ($current !== null) {
                $slash = (int) mb_strrpos($change->path, '/');
                $this->deleter->delete($server, mb_substr($change->path, 0, $slash) ?: '/', [mb_substr($change->path, $slash + 1)]);
            }
        } else {
            $this->writer->write($server, $change->path, $change->before);
        }
        $change->forceFill(['state' => FileChange::REVERTED, 'reverted_at' => now()])->save();
        Activity::event('server:file.write')->subject($server)->property('file', $change->path)->property('by', 'assistant (put back)')->log();

        return $change;
    }

    /**
     * The changes of a server, newest first (the last 30 days).
     *
     * @return Collection<int, FileChange>
     */
    public function history(Server $server): Collection
    {
        FileChange::query()->where('server_id', $server->id)->where('created_at', '<', now()->subDays(30))->delete();

        return FileChange::query()->where('server_id', $server->id)->orderByDesc('id')->limit(40)->get();
    }

    /** @return array<string, mixed> */
    public function present(FileChange $change): array
    {
        return [
            'id' => $change->id,
            'path' => $change->path,
            'summary' => $change->summary,
            'state' => $change->state,
            'created' => $change->before === null,
            'hunks' => json_decode($change->hunks, true) ?: [],
            'created_at' => $change->created_at?->toAtomString(),
            'applied_at' => $change->applied_at?->toAtomString(),
            'reverted_at' => $change->reverted_at?->toAtomString(),
        ];
    }

    /** @throws ToolError */
    private function listDirectory(Server $server, User $user, string $path): string
    {
        $this->allowTool($user, $server, 'file.read');
        $lines = collect($this->lister->list($server, $this->cleanPath($path)))->take(150)
            ->map(fn (array $item): string => ($item['name'] ?? '').(($item['file'] ?? true) ? ' ('.(int) ($item['size'] ?? 0).' bytes)' : '/'));

        return $lines->isEmpty() ? '(empty folder)' : $lines->implode("\n");
    }

    /** @throws ToolError */
    private function readFile(Server $server, User $user, string $path): string
    {
        $this->allowTool($user, $server, 'file.read-content');
        $content = $this->reader->read($server, $this->cleanPath($path), self::READ_BYTES);
        if (str_contains($content, "\0")) {
            return 'Error: this is not a text file.';
        }
        $text = SecretMask::hide($content);
        if (mb_strlen($text) > self::READ_CHARS) {
            $text = mb_substr($text, 0, self::READ_CHARS)."\n[... the rest of the file is cut ...]";
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  list<FileChange>  $proposed
     *
     * @throws ToolError
     */
    private function proposeChange(Server $server, User $user, array $arguments, array &$proposed): string
    {
        $path = $this->cleanPath((string) ($arguments['path'] ?? ''));
        $edits = array_values(array_filter((array) ($arguments['edits'] ?? []), 'is_array'));
        if ($path === '/' || $edits === []) {
            throw new ToolError('give the file and at least one edit.');
        }
        $this->allowTool($user, $server, 'file.update');
        $this->checkCount($proposed);
        $before = $this->current($server, $path);
        if ($before === null) {
            throw new ToolError("{$path} does not exist (use create_file for a new file).");
        }
        if (str_contains($before, "\0")) {
            throw new ToolError('this is not a text file.');
        }

        $after = $before;
        $hunks = [];
        foreach ($edits as $index => $edit) {
            $search = (string) ($edit['search'] ?? '');
            $replace = (string) ($edit['replace'] ?? '');
            if (str_contains($search, SecretMask::HIDDEN) || str_contains($replace, SecretMask::HIDDEN)) {
                throw new ToolError('an edit contains a hidden value: choose a search text without it, and never write (hidden).');
            }
            // The AI often writes \n where the file has \r\n.
            if (str_contains($after, "\r\n") && ! str_contains($search, "\r\n")) {
                $search = str_replace("\n", "\r\n", $search);
                $replace = str_replace("\n", "\r\n", $replace);
            }
            if (mb_trim($search) === '') {
                throw new ToolError('edit '.($index + 1).' has an empty search.');
            }
            $count = mb_substr_count($after, $search);
            if ($count !== 1) {
                throw new ToolError('edit '.($index + 1).($count === 0 ? ': the search text is not in the file (copy it exactly, read the file again).' : ": the search text is {$count} times in the file (add lines around to make it unique)."));
            }
            $after = str_replace($search, $replace, $after);
            $hunks[] = ['removed' => str_replace("\r\n", "\n", $search), 'added' => str_replace("\r\n", "\n", $replace)];
        }
        if ($after === $before) {
            throw new ToolError('the edits change nothing.');
        }

        return $this->store($server, $user, $path, (string) ($arguments['summary'] ?? ''), $before, $after, $hunks, $proposed);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  list<FileChange>  $proposed
     *
     * @throws ToolError
     */
    private function proposeFile(Server $server, User $user, array $arguments, array &$proposed): string
    {
        $path = $this->cleanPath((string) ($arguments['path'] ?? ''));
        $content = (string) ($arguments['content'] ?? '');
        if ($path === '/') {
            throw new ToolError('give the path of the new file.');
        }
        if (str_contains($content, SecretMask::HIDDEN)) {
            throw new ToolError('never write (hidden) in a file.');
        }
        $this->allowTool($user, $server, 'file.create');
        $this->checkCount($proposed);
        if ($this->current($server, $path) !== null) {
            throw new ToolError("{$path} already exists: read it and use propose_change.");
        }

        return $this->store($server, $user, $path, (string) ($arguments['summary'] ?? ''), null, $content, [['removed' => '', 'added' => $content]], $proposed);
    }

    /**
     * @param  list<array{removed: string, added: string}>  $hunks
     * @param  list<FileChange>  $proposed
     *
     * @throws ToolError
     */
    private function store(Server $server, User $user, string $path, string $summary, ?string $before, string $after, array $hunks, array &$proposed): string
    {
        if (mb_strlen($after, '8bit') > self::WRITE_BYTES) {
            throw new ToolError('the file would be too big.');
        }
        $change = FileChange::query()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'path' => mb_substr($path, 0, 255),
            'summary' => mb_substr(mb_trim($summary), 0, 255),
            'before' => $before,
            'after' => $after,
            'hunks' => (string) json_encode($hunks),
            'state' => FileChange::PROPOSED,
        ]);
        $proposed[] = $change;

        return "The change of {$path} is ready (number ".count($proposed).'). It is NOT applied: the user sees it and clicks Apply. Tell them what it does and that they can put the file back at any time.';
    }

    /** The content of a file now (null when it does not exist or cannot be read). */
    private function current(Server $server, string $path): ?string
    {
        try {
            return $this->reader->read($server, $path, self::WRITE_BYTES);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  list<FileChange>  $proposed
     *
     * @throws ToolError
     */
    private function checkCount(array $proposed): void
    {
        if (count($proposed) >= self::MAX_CHANGES) {
            throw new ToolError(self::MAX_CHANGES.' changes at most per answer.');
        }
    }

    /** @throws ToolError */
    private function allowTool(User $user, Server $server, string $permission): void
    {
        if (! $user->can($permission, $server)) {
            throw new ToolError("the user does not have the right to do this on this server ({$permission}).");
        }
    }

    /** @throws DisplayException */
    private function allow(User $user, Server $server, string $permission): void
    {
        if (! $user->can($permission, $server)) {
            throw Fail::with('forbidden');
        }
    }
}
