<?php
// Takes the look chosen on the Appearance page of the 1.x of the theme (accent colour, background, gradient, animated
// effect, dimming, blur, background picture and logo) into the settings of the Modern Indigo theme of Pterodactyl 2.0.
// Run by install.sh once the panel runs 2.0:  php import-appearance.php /var/www/pterodactyl
// It does nothing when the theme already has settings of its own (chosen on Admin > Themes): those are never replaced.
// Every value goes through the panel's own checks, the pictures through its own upload of theme images.
// Prints what it did: "imported", "kept" (settings already chosen), or "none" (nothing to take).

$panel = rtrim($argv[1] ?? '', '/');
if ($panel === '' || !is_file($panel.'/artisan')) {
    fwrite(STDERR, "Usage: php import-appearance.php /path/to/panel\n");
    exit(1);
}

// Already booted when a test includes this file.
if (!function_exists('app') || !app()->hasBeenBootstrapped()) {
    require $panel.'/vendor/autoload.php';
    $app = require $panel.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Contracts\Extensions\ReplacesExtensionSettingFiles;
use Pterodactyl\Contracts\Extensions\UpdatesExtensionSettings;
use Pterodactyl\Services\Themes\ThemeRepository;

$theme = app(ThemeRepository::class)->installed()->get('modern-indigo');
$raw = Schema::hasTable('settings') ? DB::table('settings')->where('key', 'appearance:site')->value('value') : null;
$site = json_decode((string) $raw, true);
$site = is_array($site) ? $site : [];

// The 1.x let each person choose their own look over the one of the site. When the site kept the default look, the
// look the administrators saw is the one of the first of them who chose one: that one is taken.
$personal = ['accent', 'mode', 'gradient', 'effect'];
$isDefault = fn (array $look): bool => ($look['accent'] ?? 'blue') === 'blue' && ($look['mode'] ?? 'gradient') === 'gradient'
    && ($look['gradient'] ?? 'liquid') === 'liquid' && empty($look['image']) && empty($look['logo']);
if ($isDefault($site) && Schema::hasColumn('users', 'appearance')) {
    foreach (DB::table('users')->where('root_admin', true)->whereNotNull('appearance')->orderBy('id')->pluck('appearance') as $json) {
        $look = json_decode((string) $json, true);
        if (!is_array($look)) {
            continue;
        }
        $look = array_filter(array_intersect_key($look, array_flip($personal)), fn ($value): bool => $value !== 'default');
        if ($look !== []) {
            $site = array_merge($site, $look);
            break;
        }
    }
}
if ($theme === null || $site === []) {
    echo 'none';
    exit(0);
}

// Settings already chosen on Admin > Themes: they stay.
$chosen = DB::table('extension_settings')->where('extension', 'modern-indigo')->where('key', 'like', 'theme.%')->exists();
if ($chosen) {
    echo 'kept';
    exit(0);
}

$definition = app(ThemeRepository::class)->settings($theme);
$values = [];
$lists = [
    'accent' => ['blue', 'indigo', 'purple', 'pink', 'red', 'orange', 'green', 'teal', 'graphite'],
    'gradient' => ['liquid', 'midnight', 'ocean', 'sunset', 'forest'],
    'effect' => ['aurora', 'silk', 'plasma', 'waves', 'lines', 'glow', 'beams', 'stars', 'bubbles'],
];
foreach ($lists as $key => $allowed) {
    if (in_array($site[$key] ?? null, $allowed, true)) {
        $values[$key] = $site[$key];
    }
}
// The 1.x called the background "mode".
if (in_array($site['mode'] ?? null, ['gradient', 'animated'], true)) {
    $values['background'] = $site['mode'];
}
foreach (['dim' => [0, 80], 'blur' => [0, 30]] as $key => [$min, $max]) {
    if (isset($site[$key]) && is_numeric($site[$key])) {
        $values[$key] = max($min, min($max, (int) $site[$key]));
    }
}

$done = [];
try {
    if ($values !== []) {
        app(UpdatesExtensionSettings::class)->update($definition, $values);
        $done = array_keys($values);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'The settings could not be taken: '.$e->getMessage()."\n");
}

// The pictures of the 1.x, in storage/app/appearance (copied with storage/app by install.sh).
$folder = storage_path('app/appearance');
$pictures = ['image' => ['background', ['png', 'jpg', 'webp', 'gif']], 'logo' => ['logo', ['png', 'jpg', 'webp', 'gif', 'svg']]];
foreach ($pictures as $setting => [$name, $extensions]) {
    $stored = $site[$setting] ?? null;
    if (!is_string($stored) || preg_match('/^'.$name.'\.('.implode('|', $extensions).')$/', $stored) !== 1 || !is_file($folder.'/'.$stored)) {
        continue;
    }
    try {
        app(ReplacesExtensionSettingFiles::class)->replace($definition, $setting, new UploadedFile($folder.'/'.$stored, $stored, null, null, true));
        $done[] = $setting;
    } catch (Throwable $e) {
        fwrite(STDERR, "The {$setting} picture could not be taken: ".$e->getMessage()."\n");
    }
}
// A background picture was the background of the 1.x only once the picture is there.
if (($site['mode'] ?? null) === 'image' && in_array('image', $done, true)) {
    try {
        app(UpdatesExtensionSettings::class)->update($definition, ['background' => 'image']);
    } catch (Throwable) {
        // The gradient stays.
    }
}

echo $done === [] ? 'none' : 'imported';
