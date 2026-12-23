<?php

declare(strict_types=1);

namespace ModernIndigo\Assistant;

use ModernIndigo\Assistant\Services\AssistantSettings;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

/**
 * The AI assistant of Modern Indigo on Pterodactyl 2: on each server, an assistant (Groq) that reads the console and
 * the files and prepares fixes the person applies or puts back; and the connector of the Claude app (MCP), to drive
 * one's servers from Claude.
 */
class AssistantProvider extends ExtensionProvider
{
    public function register(): void
    {
        $this->app->singleton(AssistantSettings::class);
    }

    public function boot(): void
    {
        $this->loadExtensionTranslations();

        // /api/client/extensions/mi-assistant, /api/client/servers/{server}/extensions/mi-assistant, /api/admin/extensions/mi-assistant
        $this->registerApiRoutes();
        // /mcp/<secret>
        $this->registerRootRoutes($this->extensionPath('routes', 'mcp.php'), 'mcp');

        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('enabled', 'enabled', false, ['nullable', 'boolean'])->field('toggle')
                ->label('AI assistant on the servers')->help('An "AI assistant" page on each server, for the people who can see its console.'),
            Setting::make('groq_key', 'groq_key', '', ['nullable', 'string', 'max:300'])->field('password')
                ->label('Groq API key')->help('Free at console.groq.com > API Keys (starts with gsk_).'),
            Setting::make('model', 'model', AssistantSettings::DEFAULT_MODEL, ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9._:\/-]+$/'])
                ->label('Model')->help('For example: '.implode(', ', AssistantSettings::SUGGESTED_MODELS).'.'),
            Setting::make('audience', 'audience', 'all', ['nullable', 'in:all,staff'])->field('select', [
                ['value' => 'all', 'label' => 'Everyone who sees the console of a server'],
                ['value' => 'staff', 'label' => 'Administrators only'],
            ])->label('Who may use it'),
            Setting::make('daily', 'daily', 40, ['nullable', 'integer', 'min:0', 'max:10000'])->field('number')
                ->label('Questions a day per person')->help('0: no limit.'),
        ]));
    }
}
