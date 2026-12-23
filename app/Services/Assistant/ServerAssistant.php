<?php

namespace Pterodactyl\Services\Assistant;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Permission;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Services\Servers\StartupCommandService;

/**
 * The AI assistant of a server: it gets what the server is (the game, its egg, its image, its start command, its
 * settings with the secrets hidden, its files and the end of its console) and answers the questions of its owner about
 * bugs, crashes and settings, through the API of Groq.
 */
class ServerAssistant
{
    private const ENDPOINT = 'https://api.groq.com/openai/v1/chat/completions';

    // Rounds of tools (reading files, preparing changes) before the AI has to answer.
    private const TOOL_ROUNDS = 8;

    // What is sent at most: lines of console, characters of console, messages of the conversation, characters of one.
    // Kept small: the free plan of Groq counts the tokens of a minute (about 8000 for some models), and every round
    // of tools sends everything again.
    private const CONSOLE_LINES = 150;
    private const CONSOLE_CHARS = 6000;
    // The longest answer asked (counted by Groq in the limit of the minute too).
    private const ANSWER_TOKENS = 2048;
    private const HISTORY = 12;
    private const MESSAGE_CHARS = 4000;

    // The settings of a server whose value is never sent (keys, passwords, licences...).
    private const SECRET = '/(KEY|TOKEN|PASS|SECRET|LICEN[CS]E|RCON|AUTH|WEBHOOK|API|STEAM_ACC|PRIVATE|CREDENTIAL)/i';

    public function __construct(
        private AssistantSettings $settings,
        private StartupCommandService $startup,
        private DaemonFileRepository $files,
        private AssistantFiles $assistantFiles,
    ) {
    }

    /**
     * How many questions the person may still ask today (null when there is no limit).
     */
    public function remaining(User $user): ?int
    {
        $daily = $this->settings->daily();

        return $daily === 0 ? null : max(0, $daily - (int) Cache::get($this->counterKey($user), 0));
    }

    /**
     * Answers the last question of the conversation. The AI may read files of the server and prepare changes of
     * them on the way: the changes are given back with the answer, none is applied.
     *
     * @param array<int, array{role: string, content: string}> $messages
     *
     * @return array{answer: string, changes: array<int, \Pterodactyl\Models\AssistantFileChange>}
     *
     * @throws DisplayException
     */
    public function ask(Server $server, User $user, array $messages, string $console, ?string $status): array
    {
        if (!$this->settings->allows($user)) {
            throw new DisplayException('The AI assistant is not available.');
        }
        $remaining = $this->remaining($user);
        if ($remaining !== null && $remaining <= 0) {
            throw new DisplayException('You asked the AI assistant all the questions allowed for today. Come back tomorrow.');
        }

        $conversation = [
            ['role' => 'system', 'content' => $this->instructions($user)],
            ['role' => 'system', 'content' => $this->context($server, $user, $console, $status)],
        ];
        foreach (array_slice($messages, -self::HISTORY) as $message) {
            $conversation[] = [
                'role' => $message['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => mb_substr($this->hideSecrets((string) $message['content']), 0, self::MESSAGE_CHARS),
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
            if (!$calls) {
                $answer = trim((string) ($message['content'] ?? ''));
                break;
            }
            $conversation[] = ['role' => 'assistant', 'content' => ($message['content'] ?? '') !== '' ? $message['content'] : null, 'tool_calls' => $calls];
            foreach ($calls as $call) {
                $arguments = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                $result = $this->assistantFiles->run($server, $user, (string) ($call['function']['name'] ?? ''), is_array($arguments) ? $arguments : [], $proposed);
                $conversation[] = ['role' => 'tool', 'tool_call_id' => (string) ($call['id'] ?? ''), 'content' => $result];
            }
        }
        if ($answer === '') {
            if (!$proposed) {
                throw new DisplayException('The AI gave an empty answer. Ask again, a bit differently.');
            }
            $answer = '…';
        }

        $key = $this->counterKey($user);
        Cache::add($key, 0, now()->endOfDay());
        Cache::increment($key);

        return ['answer' => $answer, 'changes' => $proposed];
    }

    /**
     * A tiny question to check the key and the model (Admin > AI assistant).
     *
     * @throws DisplayException
     */
    public function test(): string
    {
        $answer = trim((string) ($this->request([['role' => 'user', 'content' => 'Answer with the single word OK.']], 300, null)['content'] ?? ''));
        if ($answer === '') {
            throw new DisplayException('The AI gave an empty answer. Ask again, a bit differently.');
        }

        return $answer;
    }

    /**
     * What the assistant is and how it answers.
     */
    public function instructions(User $user): string
    {
        $language = ['fr' => 'French', 'en' => 'English', 'de' => 'German', 'es' => 'Spanish', 'it' => 'Italian', 'pt' => 'Portuguese', 'nl' => 'Dutch', 'pl' => 'Polish'][substr((string) ($user->language ?: 'en'), 0, 2)] ?? 'the language of the user';

        return implode("\n", [
            'You are the assistant of a game server hosting panel (Pterodactyl). You help the owner of ONE server, whose details and console are given below, to understand and fix problems: crashes, errors, mods and plugins, configuration, performance, connection issues, and how to use the panel.',
            '',
            'How you work:',
            '- First identify the game or software (from the egg, the Docker image, the start command and the files) and use what you know about it specifically: its usual errors, its configuration files, its mods, its versions.',
            '- Read the console carefully. Quote the exact line(s) that show the problem, explain in simple words what they mean and the most likely cause.',
            '- Give concrete, numbered steps the user can do in the panel: the tabs are Console, Files (edit config files), Databases, Schedules, Users, Backups, Network (ports), Startup (start command, variables, Docker image / version), Settings (reinstall, SFTP) and Activity. Name the exact file and the exact setting to change.',
            '- Several errors: start with the one that stops the server, then the others. Repeated warnings that do not stop the server can be mentioned briefly.',
            '- If the information is not enough, say what is missing (for example the full error, a config file or the version) and ask for it. Never invent a cause, a file or a setting: say when you are not sure.',
            '- Never ask for passwords, tokens or license keys, and never repeat one. Values shown as (hidden) are secret.',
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
            "Always answer in $language.",
        ]);
    }

    /**
     * What the assistant knows about the server.
     */
    public function context(Server $server, User $user, string $console, ?string $status): string
    {
        $server->loadMissing(['egg', 'nest', 'allocation']);
        $egg = $server->egg;
        $lines = ['# The server', '- Name: ' . $server->name];
        if ($server->description) {
            $lines[] = '- Description: ' . Str::limit((string) $server->description, 200);
        }
        $lines[] = '- Game / software (nest and egg): ' . ($server->nest->name ?? '?') . ' / ' . ($egg->name ?? '?');
        if ($egg && $egg->description) {
            $lines[] = '- About the egg: ' . Str::limit(trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $egg->description))), 300);
        }
        $lines[] = '- Docker image: ' . $server->image;
        $lines[] = '- State: ' . ($status ?: 'unknown');
        $lines[] = sprintf(
            '- Limits: memory %s, disk %s, CPU %s, swap %s MB',
            $server->memory ? $server->memory . ' MB' : 'unlimited',
            $server->disk ? $server->disk . ' MB' : 'unlimited',
            $server->cpu ? $server->cpu . '% (100% = 1 core)' : 'unlimited',
            $server->swap
        );
        if ($server->allocation) {
            $lines[] = '- Main port: ' . $server->allocation->port;
        }

        if ($user->can(Permission::ACTION_STARTUP_READ, $server)) {
            $variables = $server->variables()->get()->filter(fn (EggVariable $v) => $v->user_viewable);
            // The values of the secret settings are taken out of the command too.
            $secrets = $variables->filter(fn (EggVariable $v) => preg_match(self::SECRET, $v->env_variable . ' ' . $v->name) === 1)
                ->map(fn (EggVariable $v) => (string) ($v->server_value ?? $v->default_value))
                ->filter(fn (string $value) => mb_strlen($value) >= 3)->values()->all();
            $lines[] = '- Start command: ' . $this->hideSecrets(str_replace($secrets, SecretMask::HIDDEN, $this->startup->handle($server, false)));
            if ($variables->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '# Startup variables (Startup tab)';
                foreach ($variables as $variable) {
                    $value = (string) ($variable->server_value ?? $variable->default_value);
                    $secret = preg_match(self::SECRET, $variable->env_variable . ' ' . $variable->name) === 1;
                    $lines[] = sprintf('- %s (%s) = %s', $variable->name, $variable->env_variable, $secret ? ($value === '' ? '(empty)' : '(hidden)') : Str::limit($value, 200));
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
        $text = $this->cleanConsole($console);
        $lines[] = $text === '' ? '(empty: the server printed nothing since the page was opened)' : "```\n" . $text . "\n```";

        return implode("\n", $lines);
    }

    /**
     * The last lines of the console, without colours, with secrets hidden, not too long.
     */
    public function cleanConsole(string $console): string
    {
        $text = (string) preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $console);
        $text = str_replace("\r", '', $text);
        $lines = array_slice($this->collapse(explode("\n", rtrim($text))), -self::CONSOLE_LINES);
        $text = $this->hideSecrets(implode("\n", $lines));
        if (mb_strlen($text) > self::CONSOLE_CHARS) {
            $text = '[...]' . mb_substr($text, -self::CONSOLE_CHARS);
        }

        return trim($text, "\n");
    }

    /**
     * The same line many times in a row (an error repeated every tick, with or without its time) becomes one line
     * with how many times it came: 200 lines of the same error say no more than one, and cost 200 times the tokens.
     *
     * @param array<int, string> $lines
     *
     * @return array<int, string>
     */
    public function collapse(array $lines): array
    {
        // Groups of the same line in a row: [first line, key, how many].
        $groups = [];
        foreach ($lines as $line) {
            // Without the time at the start, two lines of the same error are the same.
            $key = trim((string) preg_replace('/^\s*\[?\d{1,4}[-\/:.]\d{1,2}([-\/:.T ]\d{1,2}){0,4}([.,]\d+)?\]?\s*/', '', $line));
            $last = count($groups) - 1;
            if ($last >= 0 && $groups[$last][1] === $key) {
                $groups[$last][2]++;
            } else {
                $groups[] = [$line, $key, 1];
            }
        }

        return array_map(fn (array $group) => $group[2] > 1 ? $group[0] . '   [x' . $group[2] . ']' : $group[0], $groups);
    }

    /**
     * Hides what looks like a key, a token or a password.
     */
    public function hideSecrets(string $text): string
    {
        return SecretMask::hide($text);
    }

    /**
     * Asks Groq; gives back the message of the AI (its text, or the tools it wants to call).
     *
     * @param array<int, array<string, mixed>> $messages
     *
     * @throws DisplayException
     */
    private function request(array $messages, int $maxTokens, ?array $tools, bool $retried = false): array
    {
        $key = $this->settings->key();
        if ($key === null) {
            throw new DisplayException('The AI assistant has no Groq key.');
        }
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
                ], fn ($value) => $value !== null));
        } catch (\Throwable) {
            throw new DisplayException('The AI could not be reached. Try again in a moment.');
        }

        if ($response->status() === 401) {
            throw new DisplayException('The Groq key of the AI assistant is wrong (Admin > AI assistant).');
        }
        if ($response->status() === 429 || $response->status() === 413) {
            $error = (string) $response->json('error.message', '');
            // A short wait asked by Groq: wait and ask again, once.
            $wait = $this->retryAfter($error, (string) $response->header('retry-after'));
            if (!$retried && $response->status() === 429 && $wait !== null && $wait <= 20) {
                usleep((int) (($wait + 0.5) * 1000000));

                return $this->request($messages, $maxTokens, $tools, true);
            }
            $numbers = preg_match('/Limit\s+\d+[^.]*/i', $error, $m) ? ' (Groq: ' . trim($m[0]) . ')' : '';
            if (preg_match('/per day|TPD|RPD/i', $error)) {
                throw new DisplayException('The AI model reached its limit of the day on Groq. Try again tomorrow, or choose another model in Admin > AI assistant.' . $numbers);
            }
            if ($response->status() === 413 || preg_match('/per minute|TPM/i', $error)) {
                throw new DisplayException('The question is too big for the limit per minute of Groq. Try again in a minute; if it keeps happening, choose a model with a higher limit in Admin > AI assistant.' . $numbers);
            }
            throw new DisplayException('The AI is busy right now (limit of Groq). Try again in a minute.' . $numbers);
        }
        if ($response->status() === 404 || str_contains((string) $response->json('error.code'), 'model_not_found')) {
            throw new DisplayException("The AI model \"$model\" is not available on Groq: choose another one in Admin > AI assistant.");
        }
        if ($response->status() === 400 && str_contains((string) $response->json('error.code'), 'tool_use_failed')) {
            throw new DisplayException('The AI made a mistake while preparing its answer. Ask again.');
        }
        if (!$response->successful()) {
            throw new DisplayException('The AI did not answer (' . $response->status() . '). Try again in a moment.');
        }

        return (array) $response->json('choices.0.message', []);
    }

    /**
     * How long Groq asks to wait, in seconds ("try again in 7.42s", "1m2.5s", or the Retry-After header).
     */
    private function retryAfter(string $error, string $header): ?float
    {
        if (preg_match('/try again in\s+(?:(\d+)m)?([\d.]+)s/i', $error, $m)) {
            return (int) ($m[1] ?: 0) * 60 + (float) $m[2];
        }

        return is_numeric($header) ? (float) $header : null;
    }

    /**
     * The names of the files and folders at the root of the server (null when they cannot be read).
     *
     * @return array<int, string>|null
     */
    private function rootFiles(Server $server, User $user): ?array
    {
        if (!$user->can(Permission::ACTION_FILE_READ, $server)) {
            return null;
        }
        try {
            $list = $this->files->setServer($server)->getDirectory('/');
        } catch (\Throwable) {
            return null;
        }

        return collect($list)->take(80)->map(fn ($item) => ((string) ($item['name'] ?? '')) . (($item['file'] ?? true) ? '' : '/'))
            ->filter(fn ($name) => $name !== '' && $name !== '/')->values()->all();
    }

    private function counterKey(User $user): string
    {
        return 'assistant:asked:' . $user->id . ':' . now()->format('Y-m-d');
    }
}
