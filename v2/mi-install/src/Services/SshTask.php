<?php

declare(strict_types=1);

namespace ModernIndigo\Install\Services;

use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Pterodactyl\Exceptions\DisplayException;
use Symfony\Component\Process\PhpExecutableFinder;
use Throwable;

/**
 * Something the panel does on a machine over SSH (a password used once, or the key of the panel), as on 1.x: it runs in
 * a process of its own, started with an artisan command, and writes what the machine says to a log the page follows.
 * The request (with the password) is encrypted on disk, read once, then removed.
 */
abstract class SshTask
{
    protected const int LIMIT = 1800;

    public function __construct(protected readonly PanelKey $key) {}

    /** The name of the files of this task (one task of a kind at a time). */
    abstract protected function slot(): string;

    /** The artisan command that runs the task. */
    abstract protected function command(): string;

    /**
     * The bash script run on the machine, as root.
     *
     * @param  array<string, mixed>  $request
     */
    abstract protected function script(array $request): string;

    /**
     * What to do once the script worked; returns why it failed, or null.
     *
     * @param  array<string, mixed>  $request
     * @param  callable(string): void  $log
     */
    protected function finish(array $request, callable $log): ?string
    {
        return null;
    }

    /** Why the script stopped, from the end of its log; null for the general sentence. */
    protected function explainLog(string $end): ?string
    {
        if (str_contains($end, 'sudo:')) {
            return trans('ext-mi-install::messages.errors.sudo');
        }

        return null;
    }

    /**
     * Words of the log to hide (secrets of the request).
     *
     * @param  array<string, mixed>  $request
     * @return list<string>
     */
    protected function secrets(array $request): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $state = $this->readState();
        $running = ($state['state'] ?? null) === 'running';
        $age = time() - (int) ($state['started_at'] ?? 0);

        if ($running && ! is_file($this->path('log')) && $age > 40) {
            @unlink($this->path('request'));
            $state = $this->writeState(array_merge($state, ['state' => 'failed', 'finished_at' => time(), 'message' => trans('ext-mi-install::messages.errors.no_start')]));
        } elseif ($running && $age > static::LIMIT + 120) {
            $state = $this->writeState(array_merge($state, ['state' => 'failed', 'finished_at' => time(), 'message' => trans('ext-mi-install::messages.errors.no_answer')]));
        }

        return array_merge((array) ($state['extra'] ?? []), [
            'state' => $state['state'] ?? 'idle',
            'message' => $state['message'] ?? null,
            'started_at' => $state['started_at'] ?? null,
            'finished_at' => $state['finished_at'] ?? null,
            'log' => $this->tail(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data  host, port, user, password and what the task needs
     *
     * @throws DisplayException
     */
    public function launch(array $data): void
    {
        $state = $this->readState();
        if (($state['state'] ?? null) === 'running' && time() - (int) ($state['started_at'] ?? 0) < static::LIMIT) {
            throw new DisplayException(trans('ext-mi-install::messages.errors.running'));
        }

        @unlink($this->path('log'));
        file_put_contents($this->path('request'), Crypt::encryptString((string) json_encode($data)));
        @chmod($this->path('request'), 0600);
        $this->writeState(['state' => 'running', 'message' => null, 'extra' => [], 'started_at' => time(), 'finished_at' => null]);
        $this->spawn('setsid nohup '.escapeshellarg($this->php()).' '.escapeshellarg(base_path('artisan')).' '.$this->command().' > /dev/null 2>&1 &');
    }

    /** Starts the command in the background; a failure is seen by status() after a few seconds. */
    protected function spawn(string $command): void
    {
        try {
            exec($command);
        } catch (Throwable) {
        }
    }

    public function run(): bool
    {
        $file = $this->path('request');
        if (! is_file($file)) {
            return false;
        }
        try {
            /** @var array<string, mixed> $request */
            $request = json_decode(Crypt::decryptString((string) file_get_contents($file)), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            @unlink($file);
        }

        $secrets = array_values(array_filter(array_merge($this->secrets($request), [(string) ($request['password'] ?? '')]), fn (string $secret): bool => $secret !== ''));
        $log = function (string $text) use ($secrets): void {
            file_put_contents($this->path('log'), $secrets !== [] ? str_replace($secrets, '••••••••', $text) : $text, FILE_APPEND);
        };
        $fail = function (string $message) use ($log): bool {
            $log("\n✗ ".$message."\n");
            $this->writeState(array_merge($this->readState(), ['state' => 'failed', 'message' => $message, 'finished_at' => time()]));

            return false;
        };

        $hasPassword = ! empty($request['password']);
        $log('→ ssh '.$request['user'].'@'.$request['host'].':'.$request['port']."\n");
        try {
            $ssh = new SSH2((string) $request['host'], (int) $request['port'], 15);
            $credential = $hasPassword ? (string) $request['password'] : PublicKeyLoader::load((string) file_get_contents($this->key->privateKeyPath()));
            if (! $ssh->login((string) $request['user'], $credential)) {
                return $fail(trans($hasPassword ? 'ext-mi-install::messages.errors.password' : 'ext-mi-install::messages.errors.key'));
            }
        } catch (Throwable $exception) {
            return $fail(trans('ext-mi-install::messages.errors.connect', ['error' => $exception->getMessage()]));
        }
        unset($credential);
        $this->connected($ssh, $log);

        $command = 'bash -c '.$this->quote($this->script($request));
        if ($request['user'] !== 'root') {
            $command = 'sudo -n '.$command;
        }
        $ssh->setTimeout(static::LIMIT);
        $ssh->exec($command, function (string $chunk) use ($log): bool {
            $log($chunk);

            return false;
        });
        $status = $ssh->getExitStatus();
        $ssh->disconnect();
        if ($status !== 0) {
            if ($status === false) {
                return $fail(trans('ext-mi-install::messages.errors.timeout'));
            }

            return $fail($this->explainLog(mb_strtolower(mb_substr($this->tail(), -4000))) ?? trans('ext-mi-install::messages.errors.code', ['code' => $status]));
        }

        try {
            $problem = $this->finish($request, $log);
        } catch (Throwable $exception) {
            $problem = mb_substr($exception->getMessage(), 0, 300);
        }
        if ($problem !== null) {
            return $fail($problem);
        }

        $this->writeState(array_merge($this->readState(), ['state' => 'done', 'message' => null, 'finished_at' => time()]));

        return true;
    }

    /** @param callable(string): void $log */
    protected function connected(SSH2 $ssh, callable $log): void
    {
        $log("✓ Connected.\n\n");
    }

    /**
     * Keeps a value the page gets with the state (the id of what was made...).
     *
     * @param  array<string, mixed>  $extra
     */
    protected function remember(array $extra): void
    {
        $state = $this->readState();
        $state['extra'] = array_merge((array) ($state['extra'] ?? []), $extra);
        $this->writeState($state);
    }

    /** Quotes a word for the bash of the machine (always a Linux machine, whatever the system of the panel). */
    protected function quote(string $value): string
    {
        return "'".str_replace("'", "'\\''", $value)."'";
    }

    /** The last lines of the log, without colours, and with lines redrawn by progress bars kept as their last state. */
    protected function tail(): string
    {
        $file = $this->path('log');
        if (! is_file($file)) {
            return '';
        }
        $size = filesize($file) ?: 0;
        $text = (string) file_get_contents($file, false, null, max(0, $size - 65536));
        $text = (string) preg_replace('/\e\[[0-9;?]*[ -\/]*[@-~]/', '', $text);
        $lines = array_map(function (string $line): string {
            $parts = explode("\r", rtrim($line, "\r"));

            return (string) end($parts);
        }, explode("\n", str_replace("\r\n", "\n", $text)));

        return implode("\n", array_slice($lines, -400));
    }

    private function php(): string
    {
        return (new PhpExecutableFinder())->find(false) ?: 'php';
    }

    /** @return array<string, mixed> */
    private function readState(): array
    {
        $file = $this->path('state');

        return is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function writeState(array $state): array
    {
        file_put_contents($this->path('state'), json_encode($state));

        return $state;
    }

    private function path(string $kind): string
    {
        return $this->key->directory().'/'.$this->slot().'.'.$kind;
    }
}
