<?php
// Moves the profile pictures of the 1.x of the theme into the ones of Pterodactyl 2.0. Run by "install.sh --to-v2"
// once the panel runs 2.0:  php import-avatars.php /var/www/pterodactyl
// The 1.x kept the file name in users.avatar (renamed mi_v1_avatar before the migrations of 2.0, which add their own
// users.avatar) and the file in storage/app/avatars. Each picture goes through the 2.0's own action, which checks it
// and stores it where 2.0 serves avatars from. Prints how many were moved; a picture that fails is skipped.

$panel = rtrim($argv[1] ?? '', '/');
if ($panel === '' || !is_file($panel.'/artisan')) {
    fwrite(STDERR, "Usage: php import-avatars.php /path/to/panel\n");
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
use Pterodactyl\Contracts\Users\ReplacesUserAvatars;
use Pterodactyl\Models\User;

if (!Schema::hasColumn('users', 'mi_v1_avatar') || !Schema::hasColumn('users', 'avatar')) {
    echo 0;
    exit(0);
}

$moved = 0;
$rows = DB::table('users')->whereNotNull('mi_v1_avatar')->whereNull('avatar')->get(['id', 'mi_v1_avatar']);
foreach ($rows as $row) {
    $file = storage_path('app/avatars/'.basename((string) $row->mi_v1_avatar));
    if (!is_file($file)) {
        continue;
    }
    try {
        $user = User::query()->findOrFail($row->id);
        app(ReplacesUserAvatars::class)->replace($user, new UploadedFile($file, basename($file), null, null, true));
        $moved++;
    } catch (Throwable $exception) {
        fwrite(STDERR, "User {$row->id}: {$exception->getMessage()}\n");
    }
}

echo $moved;
