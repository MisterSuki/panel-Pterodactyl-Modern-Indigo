<?php

declare(strict_types=1);

namespace ModernIndigo\Files\Console;

use Illuminate\Console\Command;
use ModernIndigo\Files\Models\UserFileConversion;
use ModernIndigo\Files\Services\FileConverter;

/** Converts one file of the file hosting (started in the background by the panel, see FileConverter). */
class ConvertFileCommand extends Command
{
    protected $signature = 'mi-files:convert {id : The id of the conversion}';

    protected $description = 'Converts a file of the file hosting with ffmpeg (started by the panel).';

    public function handle(FileConverter $converter): int
    {
        $conversion = UserFileConversion::query()->where('id', (int) $this->argument('id'))->first();
        if (! $conversion instanceof UserFileConversion) {
            $this->error('This conversion does not exist.');

            return self::FAILURE;
        }
        $converter->run($conversion);

        return self::SUCCESS;
    }
}
