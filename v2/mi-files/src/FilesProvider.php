<?php

declare(strict_types=1);

namespace ModernIndigo\Files;

use ModernIndigo\Files\Console\ConvertFileCommand;
use ModernIndigo\Files\Services\FileConverter;
use ModernIndigo\Files\Services\FileHosting;
use Pterodactyl\Extensions\ExtensionProvider;

/**
 * "My files" of Modern Indigo on Pterodactyl 2: the files of the users kept on the panel, in folders, with links to
 * share them, shared folders, and the conversion with ffmpeg.
 */
class FilesProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(FileHosting::class);
        $this->app->singleton(FileConverter::class);
    }

    public function boot(): void
    {
        $this->loadExtensionViews();

        // /api/client/extensions/mi-files and /api/admin/extensions/mi-files
        $this->registerApiRoutes();
        // /f/<token> and /d/<token>
        $this->registerRootRoutes($this->extensionPath('routes', 'file.php'), 'f');
        $this->registerRootRoutes($this->extensionPath('routes', 'folder.php'), 'd');

        $this->registerCommands([ConvertFileCommand::class]);
    }
}
