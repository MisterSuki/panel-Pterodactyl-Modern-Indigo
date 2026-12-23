<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use ModernIndigo\Assistant\Models\FileChange;
use Pterodactyl\Contracts\Files\ListsDirectories;
use Pterodactyl\Contracts\Servers\ReadsServerLogs;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * The AI assistant of a server: it gets what the server is (its game, its egg, its image, its start command, its
 * settings with the secrets hidden, its files and the end of its console, read by the panel itself) and answers the
 * questions of the person about bugs, crashes and settings, through the API of Groq. It may read files and prepare
 * changes of them on the way: none is written until the person applies it.
 */
class ServerAssistant
{
    private const string ENDPOINT = 'https://api.groq.com/openai/v1/chat/completions';

    /** Rounds of tools (reading files, preparing changes) before the AI has to answer. */
    private const int TOOL_ROUNDS = 8;

    /**
     * What is sent at most. Kept small: the free plan of Groq counts the tokens of a minute (about 8000 for some
     * models), and every round of tools sends everything again.
     */
    private const int CONSOLE_LINES = 100;

    private const int CONSOLE_CHARS = 6000;

    private const int ANSWER_TOKENS = 2048;

    private const int HISTORY = 12;

    private const int MESSAGE_CHARS = 4000;

    /** The settings of a server whose value is never sent (keys, passwords, licences...). */
    private const string SECRET = '/(KEY|TOKEN|PASS|SECRET|LICEN[CS]E|RCON|AUTH|WEBHOOK|API|STEAM_ACC|PRIVATE|CREDENTIAL)/i';

    private const array LANGUAGES = ['fr' => 'French', 'en' => 'English', 'de' => 'German', 'es' => 'Spanish', 'it' => 'Italian', 'pt' => 'Portuguese', 'nl' => 'Dutch', 'pl' => 'Polish'];

    public function __construct(
        private AssistantSettings $settings,
        private AssistantFiles $files,
        private ReadsServerLogs $logs,
        private ReadsServerState $state,
        private ListsDirectories $lister,
    ) {}

    /** How many questions the person may still ask today (null when there is no limit). */
    public function remaining(User $user): ?int
    {
        $daily = $this->settings->daily();

        return $daily === 0 ? null : max(0, $daily - (int) Cache::get($this->counterKey($user), 0));
    }

    /**
     * Answers the last question of the conversation.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @return array{answer: string, changes: list<FileChange>}
     *
     * @throws DisplayException
     */
    public function ask(Server $server, User $user, array $messages): array
    {
        if (! $this->settings->allows($user)) {
            throw Fail::with('unavailable');
        }
        $remaining = $this->remaining($user);
        if ($remaining !== null && $remaining <= 0) {
            throw Fail::with('daily_limit');
        }

        $conversation = [
            ['role' => 'system', 'content' => $this->instructions($user)],
            ['role' => 'system', 'content' => $this->context($server, $user)],
        ];
        foreach (array_slice($messages, -self::HISTORY) as $message) {
            $conversation[] = [
                'role' => $message['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => mb_substr(SecretMask::hide($message['content']), 0, self::MESSAGE_CHARS),
            ];
        }

        // Several rounds, and maybe a short wait asked by Groq: more than the usual 30 seconds of PHP.
        @set_time_limit(170);
        $proposed = [];
        $answer = '';
        for ($round = 0; $round < self::TOOL_ROUNDS; $round++) {
            // The last round has no tools: the AI has to answer with what it found.
            $last = $round === self::TOOL_ROUNDS - 1;
            $message = $this->request($conversation, self::ANSWER_TOKENS, $last ? null : AssistantFiles::tools());
            $calls = array_values(array_filter((array) ($message['tool_calls'] ?? []), 'is_array'));
            if ($calls === []) {
                $answer = mb_trim((string) ($message['content'] ?? ''));
                break;
            }
            $conversation[] = ['role' => 'assistant', 'content' => ($message['content'] ?? '') !== '' ? $message['content'] : null, 'tool_calls' => $calls];
            foreach ($calls as $call) {
                $arguments = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                $result = $this->files->run($server, $user, (string) ($call['function']['name'] ?? ''), is_array($arguments) ? $arguments : [], $proposed);
                $conversation[] = ['role' => 'tool', 'tool_call_id' => (string) ($call['id'] ?? ''), 'content' => $result];
            }
        }
        if ($answer === '') {
            if ($proposed === []) {
                throw Fail::with('empty_answer');
            }
            $answer = '…';
        }

        $key = $this->counterKey($user);
        Cache::add($key, 0, now()->endOfDay());
        Cache::increment($key);

        return ['answer' => $answer, 'changes' => $proposed];
    }

    /**
     * A tiny question to check the key and the model (admin page).
     *
     * @throws DisplayException
     */
    public function test(): string
    {
        $answer = mb_trim((string) ($this->request([['role' => 'user', 'content' => 'Answer with the single word OK.']], 300, null)['content'] ?? ''));
        if ($answer === '') {
            throw Fail::with('empty_answer');
        }

        return $answer;
    }

    /** What the assistant is and how it answers. */
    public function instructions(User $user): string
    {
        $language = self::LANGUAGES[mb_substr((string) ($user->language ?: 'en'), 0, 2)] ?? 'the language of the user';

        return implode("\n", [
            'You are the assistant of a game server hosting panel (Pterodactyl). You help the owner of ONE server, whose details and console are given below, to understand and fix problems: crashes, errors, mods and plugins, configuration, performance, connection issues, and how to use the panel.',
            '',
            'How you work:',
            '- First identify the game or software (from the egg, the Docker image, the start command and the files) and use what you know about it specifically: its usual errors, its configuration files, its mods, its versions.',
            '- Read the console carefully. Quote the exact line(s) that show the problem, explain in simple words what they mean and the most likely cause.',
            '- Give concrete, numbered steps the user can do in the panel: the pages are Console, Files (edit config files), Databases, Schedules, Users, Backups, Network (ports), Startup (start command, variables, Docker image / version), Settings (reinstall, SFTP) and Activity. Name the exact file and the exact setting to change.',
            '- Several errors: start with the one that stops the server, then the others. Repeated warnings that do not stop the server can be mentioned briefly.',
            '- If the information is not enough, say what is missing (for example the full error, a config file or the version) and ask for it. Never invent a cause, a file or a setting: say when you are not sure.',
            '- Never ask for passwords, tokens or license keys, and never repeat one. Values shown as (hidden) or [hidden] are secret.',
            '- The user is often a beginner: be clear and short, avoid jargon, explain the commands. Use Markdown: short paragraphs, numbered lists, `code` for files, commands and values, code blocks for config.',
            '- Stay on the subject of this server, its game and the panel.',
            '',
            'Files of the server:',
            '- You can look at the files with list_directory and read_file (the console and the list of the root are already given: read only what you need).',
            '- When the user asks you to fix, correct, change or set something up in a file, do it yourself: read the file, then call propose_change (or create_file for a new file) with exact search/replace pieces copied from the file. Several files: one call per file.',
            '- Nothing is written by you: under your answer the user sees each change (lines removed and added) with an Apply button, and can put the file back as it was at any time. So never say a change is done or applied: say what you prepared, why, and what to do after applying it (for example restart the server).',
            '- If the fix is clearly a change of a file, prepare it even if the user only asked why it fails, and say they can apply it.',
            '- If a tool answers with an error, fix your call (read the file again, copy the text exactly) and try again.',
            '- Never change a (hidden) value, and never write (hidden). You cannot run commands, restart the server or change the Startup settings: tell the user how to do that.',
            '',
            "Always answer in {$language}.",
        ]);
    }

    /** What the assistant knows about the server. */
    public function context(Server $server, User $user): string
    {
        $server->loadMissing(['egg', 'allocation']);
        $egg = $server->egg;
        $lines = ['# The server', '- Name: '.$server->name];
        if ($server->description) {
            $lines[] = '- Description: '.Str::limit((string) $server->description, 200);
        }
        $lines[] = '- Game / software (egg): '.($egg->name ?? '?');
        if ($egg && $egg->description) {
            $lines[] = '- About the egg: '.Str::limit(mb_trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $egg->description))), 300);
        }
        $lines[] = '- Docker image: '.$server->image;
        $lines[] = '- State: '.$this->runState($server);
        $lines[] = sprintf(
            '- Limits: memory %s, disk %s, CPU %s, swap %s MB',
            $server->memory ? $server->memory.' MB' : 'unlimited',
            $server->disk ? $server->disk.' MB' : 'unlimited',
            $server->cpu ? $server->cpu.'% (100% = 1 core)' : 'unlimited',
            $server->swap,
        );
        if ($server->allocation) {
            $lines[] = '- Main port: '.$server->allocation->port;
        }

        if ($user->can('startup.read', $server)) {
            $variables = $server->resolvedVariables()->filter(fn (EggVariable $variable): bool => (bool) $variable->user_viewable);
            try {
                // The values of the secret settings are taken out of the command too.
                $secrets = $variables->filter(fn (EggVariable $variable): bool => preg_match(self::SECRET, $variable->env_variable.' '.$variable->name) === 1)
                    ->map(fn (EggVariable $variable): string => (string) ($variable->server_value ?? $variable->default_value))
                    ->filter(fn (string $value): bool => mb_strlen($value) >= 3)->values()->all();
                $command = str_replace($secrets, SecretMask::HIDDEN, $server->startupCommand());
                $lines[] = '- Start command: '.SecretMask::hide($command);
            } catch (Throwable) {
                // No main port: no start command to show.
            }
            if ($variables->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '# Startup variables (Startup page)';
                foreach ($variables as $variable) {
                    $value = (string) ($variable->server_value ?? $variable->default_value);
                    $secret = preg_match(self::SECRET, $variable->env_variable.' '.$variable->name) === 1;
                    $lines[] = sprintf('- %s (%s) = %s', $variable->name, $variable->env_variable, $secret ? ($value === '' ? '(empty)' : SecretMask::HIDDEN) : Str::limit($value, 200));
                }
            }
        }

        $files = $this->rootFiles($server, $user);
        if ($files !== null) {
            $lines[] = '';
            $lines[] = '# Files at the root of the server';
            $lines[] = $files === [] ? '(empty)' : implode(', ', $files);
        }

        $lines[] = '';
        $lines[] = '# End of the console (the most recent lines last)';
        $text = $user->can('websocket.connect', $server) ? $this->console($server, self::CONSOLE_LINES) : '';
        $lines[] = $text === '' ? '(empty)' : "```\n".$text."\n```";

        return implode("\n", $lines);
    }

    /** The last lines of the console, cleaned (read by the panel from Wings; empty when the node does not answer). */
    public function console(Server $server, int $lines): string
    {
        try {
            return $this->cleanConsole(implode("\n", $this->logs->read($server, $lines)));
        } catch (Throwable) {
            return '';
        }
    }

    /** The last lines of the console, without colours, with secrets hidden, not too long. */
    public function cleanConsole(string $console): string
    {
        $text = (string) preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $console);
        $text = str_replace("\r", '', $text);
        $lines = array_slice($this->collapse(explode("\n", mb_rtrim($text))), -self::CONSOLE_LINES);
        $text = SecretMask::hide(implode("\n", $lines));
        if (mb_strlen($text) > self::CONSOLE_CHARS) {
            $text = '[...]'.mb_substr($text, -self::CONSOLE_CHARS);
        }

        return mb_trim($text, "\n");
    }

    /**
     * The same line many times in a row (an error repeated every tick, with or without its time) becomes one line with
     * how many times it came: 200 lines of the same error say no more than one, and cost 200 times the tokens.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    public function collapse(array $lines): array
    {
        $groups = [];
        foreach ($lines as $line) {
            // Without the time at the start, two lines of the same error are the same.
            $key = mb_trim((string) preg_replace('/^\s*\[?\d{1,4}[-\/:.]\d{1,2}([-\/:.T ]\d{1,2}){0,4}([.,]\d+)?\]?\s*/', '', $line));
            $last = count($groups) - 1;
            if ($last >= 0 && $groups[$last][1] === $key) {
                $groups[$last][2]++;
            } else {
                $groups[] = [$line, $key, 1];
            }
        }

        return array_map(fn (array $group): string => $group[2] > 1 ? $group[0].'   [x'.$group[2].']' : $group[0], $groups);
    }

    private function runState(Server $server): string
    {
        try {
            return $this->state->read($server)->state;
        } catch (Throwable) {
            return 'unknown';
        }
    }

    /**
     * Asks Groq; gives back the message of the AI (its text, or the tools it wants to call).
     *
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>|null  $tools
     * @return array<string, mixed>
     *
     * @throws DisplayException
     */
    private function request(array $messages, int $maxTokens, ?array $tools, bool $retried = false): array
    {
        $key = $this->settings->key() ?? throw Fail::with('no_key');
        $model = $this->settings->model();

        try {
            $response = Http::withToken($key)->acceptJson()->timeout(90)->connectTimeout(10)
                ->post(self::ENDPOINT, array_filter([
                    'model' => $model,
                    'messages' => $messages,
                    'temperature' => 0.3,
                    'max_completion_tokens' => $maxTokens,
                    'tools' => $tools,
                    'tool_choice' => $tools ? 'auto' : null,
                    // The models that reason: a short reasoning is enough to read logs, and costs less of the limit.
                    'reasoning_effort' => str_starts_with($model, 'openai/gpt-oss') ? 'low' : null,
                ], fn (mixed $value): bool => $value !== null));
        } catch (Throwable) {
            throw Fail::with('unreachable');
        }

        if ($response->status() === 401) {
            throw Fail::with('bad_key');
        }
        if (in_array($response->status(), [413, 429], true)) {
            $error = (string) $response->json('error.message', '');
            // A short wait asked by Groq: wait and ask again, once.
            $wait = $this->retryAfter($error, (string) $response->header('retry-after'));
            if (! $retried && $response->status() === 429 && $wait !== null && $wait <= 20) {
                usleep((int) (($wait + 0.5) * 1000000));

                return $this->request($messages, $maxTokens, $tools, true);
            }
            $numbers = preg_match('/Limit\s+\d+[^.]*/i', $error, $match) === 1 ? ' (Groq: '.mb_trim($match[0]).')' : '';
            if (preg_match('/per day|TPD|RPD/i', $error) === 1) {
                throw new DisplayException(Fail::text('limit_day').$numbers);
            }
            if ($response->status() === 413 || preg_match('/per minute|TPM/i', $error) === 1) {
                throw new DisplayException(Fail::text('limit_minute').$numbers);
            }

            throw new DisplayException(Fail::text('busy').$numbers);
        }
        if ($response->status() === 404 || str_contains((string) $response->json('error.code'), 'model_not_found')) {
            throw Fail::with('model', ['model' => $model]);
        }
        if ($response->status() === 400 && str_contains((string) $response->json('error.code'), 'tool_use_failed')) {
            throw Fail::with('tool_failed');
        }
        if (! $response->successful()) {
            throw Fail::with('no_answer', ['status' => $response->status()]);
        }

        return (array) $response->json('choices.0.message', []);
    }

    /** How long Groq asks to wait, in seconds ("try again in 7.42s", "1m2.5s", or the Retry-After header). */
    private function retryAfter(string $error, string $header): ?float
    {
        if (preg_match('/try again in\s+(?:(\d+)m)?([\d.]+)s/i', $error, $match) === 1) {
            return (int) ($match[1] ?: 0) * 60 + (float) $match[2];
        }

        return is_numeric($header) ? (float) $header : null;
    }

    /**
     * The names of the files and folders at the root of the server (null when they cannot be read).
     *
     * @return list<string>|null
     */
    private function rootFiles(Server $server, User $user): ?array
    {
        if (! $user->can('file.read', $server)) {
            return null;
        }
        try {
            $list = $this->lister->list($server, '/');
        } catch (Throwable) {
            return null;
        }

        return collect($list)->take(80)->map(fn (array $item): string => ($item['name'] ?? '').(($item['file'] ?? true) ? '' : '/'))
            ->filter(fn (string $name): bool => $name !== '' && $name !== '/')->values()->all();
    }

    private function counterKey(User $user): string
    {
        return 'mi-assistant:asked:'.$user->id.':'.now()->format('Y-m-d');
    }
}
