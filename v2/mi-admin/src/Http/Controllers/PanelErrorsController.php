<?php

declare(strict_types=1);

namespace ModernIndigo\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * The last errors of the panel, from its log, for the root administrators: what "An unexpected error was encountered"
 * hides, without opening a terminal. It also says when the panel cannot write its log (a file left to root by a
 * command), which turns every error the panel meant to show into that same message.
 */
class PanelErrorsController
{
    private const int ENTRIES = 15;

    private const int READ_BYTES = 2_000_000;

    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->read(storage_path('logs'), public_path('assets/extensions')));
    }

    /** @return array{problem: string|null, file: string|null, entries: list<array{time: string, level: string, message: string}>} */
    public function read(string $directory, ?string $assets = null): array
    {
        $files = glob($directory.'/*.log') ?: [];
        usort($files, fn (string $a, string $b): int => (int) filemtime($b) <=> (int) filemtime($a));

        $problem = null;
        if (! is_dir($directory) || ! is_writable($directory)) {
            $problem = sprintf('The panel cannot write in storage/logs (owner: %s).', $this->owner($directory));
        } else {
            foreach (array_slice($files, 0, 3) as $file) {
                if (! is_writable($file)) {
                    $problem = sprintf('The panel cannot write its log %s (owner: %s).', basename($file), $this->owner($file));
                    break;
                }
            }
        }

        // The built files of the extensions: the panel rewrites them to turn an extension on, which fails with "An
        // unexpected error" when root owns them (published by a command run as root).
        if ($problem === null && $assets !== null && is_dir($assets)) {
            foreach (glob($assets.'/*', GLOB_ONLYDIR) ?: [] as $extension) {
                $current = $extension.'/_current';
                if (! is_writable($extension) || (is_file($current) && ! is_writable($current))) {
                    $problem = sprintf('The panel cannot write the files of the extension %s (owner: %s), so it cannot be turned on.', basename($extension), $this->owner($extension));
                    break;
                }
            }
        }

        return ['problem' => $problem, 'file' => $files === [] ? null : basename($files[0]), 'entries' => $files === [] ? [] : $this->entries($files[0])];
    }

    /** @return list<array{time: string, level: string, message: string}> */
    private function entries(string $file): array
    {
        $size = (int) @filesize($file);
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return [];
        }
        if ($size > self::READ_BYTES) {
            fseek($handle, $size - self::READ_BYTES);
        }
        $text = (string) stream_get_contents($handle);
        fclose($handle);

        preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\] [\w-]+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/m', $text, $matches, PREG_SET_ORDER);
        $entries = [];
        foreach (array_slice($matches, -self::ENTRIES) as $match) {
            $message = preg_replace('/\s*\{"(userId|exception)".*$/s', '', $match[3]) ?? $match[3];
            $entries[] = ['time' => $match[1], 'level' => $match[2], 'message' => mb_substr(trim($message), 0, 400)];
        }

        return array_reverse($entries);
    }

    private function owner(string $path): string
    {
        $uid = @fileowner($path);
        if ($uid === false) {
            return 'unknown';
        }
        if (function_exists('posix_getpwuid')) {
            $info = posix_getpwuid($uid);
            if (is_array($info)) {
                return (string) $info['name'];
            }
        }

        return (string) $uid;
    }
}
