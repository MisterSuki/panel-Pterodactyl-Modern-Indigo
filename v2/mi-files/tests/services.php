<?php
// Exercises "My files" against a Pterodactyl 2.0 checkout, on an in-memory SQLite database (never a real one) and a
// temporary storage folder:
//   php tests/services.php /path/to/panel
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:'); putenv('CACHE_STORE=array'); putenv('QUEUE_CONNECTION=sync'); putenv('SESSION_DRIVER=array');
$_ENV['DB_CONNECTION'] = 'sqlite'; $_ENV['DB_DATABASE'] = ':memory:'; $_ENV['CACHE_STORE'] = 'array'; $_ENV['QUEUE_CONNECTION'] = 'sync';
$panel = $argv[1];
require $panel.'/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'ModernIndigo\\Files\\')) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('ModernIndigo\\Files\\'))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$app = require $panel.'/bootstrap/app.php';
$storage = sys_get_temp_dir().'/mi-files-test-'.bin2hex(random_bytes(4));
foreach (['app', 'framework/views', 'framework/cache', 'framework/sessions', 'logs'] as $dir) { mkdir($storage.'/'.$dir, 0777, true); }
$app->useStoragePath($storage);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false, 'app.url' => 'https://panel.monsite.fr']);
app('view')->addNamespace('ext-mi-files', __DIR__.'/../resources/views');

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ModernIndigo\Files\Http\Controllers\{AdminFilesController, ClientFilesController, PublicFileController, PublicFolderController};
use ModernIndigo\Files\Models\UserFile;
use ModernIndigo\Files\Services\{FileConverter, FileHosting};
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

$checks = [];
$check = function (string $name, bool $ok) use (&$checks) { $checks[] = [$name, $ok]; };
$fails = function (callable $fn, string $needle = ''): bool {
    try { $fn(); } catch (DisplayException $e) { return $needle === '' || str_contains($e->getMessage(), $needle); } catch (HttpException $e) { return $e->getStatusCode() === 404; } catch (ModelNotFoundException) { return true; }
    return false;
};

// The tables of a 1.x panel moved to 2.0: the files, and the space of one user in a column of the users.
Schema::create('users', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('username'); $t->string('email'); $t->boolean('root_admin')->default(false); $t->string('password')->default(''); $t->string('language')->default('en'); $t->unsignedBigInteger('file_quota')->nullable(); $t->unsignedBigInteger('file_max')->nullable(); $t->timestamps(); });
Schema::create('settings', function (Blueprint $t) { $t->increments('id'); $t->string('key')->unique(); $t->text('value'); });
Schema::create('extension_settings', function (Blueprint $t) { $t->increments('id'); $t->string('extension'); $t->string('key'); $t->string('scope')->default('global'); foreach (['user', 'server', 'node', 'egg', 'location', 'mount', 'database_host'] as $s) { $t->unsignedInteger($s.'_id')->nullable(); } $t->boolean('is_secret')->default(false); $t->text('value')->nullable(); $t->timestamps(); $t->unique(['extension', 'scope', 'key']); });
Schema::create('user_files', function (Blueprint $t) { $t->increments('id'); $t->char('uuid', 36)->unique(); $t->unsignedInteger('user_id'); $t->string('name', 191); $t->string('path', 191); $t->string('mime', 100); $t->unsignedBigInteger('size'); $t->string('token', 32)->unique(); $t->boolean('public')->default(true); $t->unsignedInteger('views')->default(0); $t->timestamps(); });
$now = now();
DB::table('users')->insert([
    ['id' => 1, 'username' => 'alex', 'email' => 'alex@monsite.fr', 'language' => 'fr', 'file_quota' => 3 * 1048576, 'created_at' => $now],
    ['id' => 2, 'username' => 'sam', 'email' => 'sam@monsite.fr', 'language' => 'en', 'file_quota' => null, 'created_at' => $now],
]);
DB::table('settings')->insert([['key' => 'files:enabled', 'value' => '0'], ['key' => 'files:quota_mb', 'value' => '2'], ['key' => 'files:types', 'value' => 'all'], ['key' => 'files:public', 'value' => '1']]);
// A file kept on 1.x, before folders existed.
DB::table('user_files')->insert(['uuid' => '11111111-1111-4111-8111-111111111111', 'user_id' => 2, 'name' => 'old.txt', 'path' => 'user-files/2/old', 'mime' => 'text/plain', 'size' => 4, 'token' => str_repeat('a', 24), 'public' => 1, 'created_at' => $now, 'updated_at' => $now]);
mkdir($storage.'/app/user-files/2', 0777, true);
file_put_contents($storage.'/app/user-files/2/old', 'old!');

foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) {
    (require $file)->up();
}
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) {
    (require $file)->up(); // twice: an update runs them on a panel that has them
}
$hosting = app(FileHosting::class);
$alex = User::query()->findOrFail(1); $sam = User::query()->findOrFail(2);
$check('tables made, 1.x file kept with a folder', Schema::hasTable('user_folder_shares') && Schema::hasTable('user_file_conversions') && UserFile::query()->where('name', 'old.txt')->value('folder') === '');
$check('1.x settings taken (closed, 2 MB, public links)', ! $hosting->enabled() && $hosting->config()['quota_mb'] === 2 && $hosting->config()['public'] && $hosting->config()['types'] === 'all');
$check('1.x space of one user taken', $hosting->quota($alex) === 3 * 1048576 && $hosting->quota($sam) === 2 * 1048576 && DB::table('mi_file_limits')->count() === 1);

$check('closed: nothing can be sent', $fails(fn () => $hosting->begin($alex, 'a.png', 10), 'not open'));
$hosting->save(['enabled' => true, 'quota_mb' => 2, 'types' => 'all', 'public' => true]);
$check('opened', $hosting->enabled());

$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$stream = function (string $bytes) { $s = fopen('php://memory', 'r+'); fwrite($s, $bytes); rewind($s); return $s; };
$id = $hosting->begin($alex, '../photo.png', strlen($png), 'Vacances/../2026');
$hosting->chunk($alex, $id, 0, $stream($png));
$photo = $hosting->complete($alex, $id);
$check('a picture sent: checked by what it is, folder cleaned, name cleaned', $photo->mime === 'image/png' && $photo->folder === 'Vacances/2026' && $photo->name === '..-photo.png' && is_file($hosting->path($photo)) && $hosting->inline($photo));
$check('pieces in the wrong order refused', $fails(function () use ($hosting, $alex, $stream) { $i = $hosting->begin($alex, 'b.bin', 10); $hosting->chunk($alex, $i, 1, $stream('0123456789')); }, 'wrong order'));
$check('a file bigger than announced refused', $fails(function () use ($hosting, $alex, $stream) { $i = $hosting->begin($alex, 'c.bin', 4); $hosting->chunk($alex, $i, 0, $stream('0123456789')); }, 'bigger'));
$check('a file that came incomplete refused', $fails(function () use ($hosting, $alex, $stream) { $i = $hosting->begin($alex, 'd.bin', 10); $hosting->chunk($alex, $i, 0, $stream('01234')); $hosting->complete($alex, $i); }, 'whole'));
$check('the upload of someone else cannot be used', $fails(function () use ($hosting, $alex, $sam, $stream) { $i = $hosting->begin($alex, 'e.bin', 3); $hosting->chunk($sam, $i, 0, $stream('abc')); }, 'does not exist'));
$check('over the space of the user refused', $fails(fn () => $hosting->begin($sam, 'big.bin', 3 * 1048576), 'Not enough space'));
$hosting->save(['enabled' => true, 'quota_mb' => 2, 'types' => 'media', 'public' => true]);
$check('media only: a text file refused by its name', $fails(fn () => $hosting->begin($alex, 'notes.txt', 10), 'Only pictures'));
$check('media only: a text file named .png refused by what it is', $fails(function () use ($hosting, $alex, $stream) { $i = $hosting->begin($alex, 'fake.png', 5); $hosting->chunk($alex, $i, 0, $stream('hello')); $hosting->complete($alex, $i); }, 'Only pictures'));
$hosting->save(['enabled' => true, 'quota_mb' => 2, 'types' => 'all', 'public' => true]);

// The API of the person signed in.
$client = app(ClientFilesController::class);
$as = function (User $user, array $data = [], string $method = 'GET', string $content = '') { $r = Request::create('/', $method, $data, [], [], [], $content); $r->setUserResolver(fn () => $user); return $r; };
$direct = $client->direct($as($alex, ['name' => 'page.html', 'size' => 28, 'folder' => 'Vacances'], 'POST', '<script>alert(1)</script>xxx'))->getData(true)['data'];
$check('a small file sent in one request', $direct['name'] === 'page.html' && $direct['folder'] === 'Vacances' && $direct['inline'] === false);
$index = $client->index($as($alex))->getData(true);
$check('the list shows only the files of the person, with the space', count($index['data']) === 2 && $index['meta']['quota'] === 3 * 1048576 && $index['meta']['used'] === strlen($png) + 28 && $index['meta']['public_allowed'] === true);
$check('the files of someone else cannot be changed', $fails(fn () => $client->update($as($sam, ['name' => 'x'], 'PATCH'), $photo->uuid)));
$renamed = $client->update($as($alex, ['name' => 'plage.png', 'public' => false], 'PATCH'), $photo->uuid)->getData(true)['data'];
$check('rename and make private', $renamed['name'] === 'plage.png' && $renamed['public'] === false);

// The links.
$public = app(PublicFileController::class);
$open = function (string $token, ?User $user = null, array $query = []) use ($public) { $r = Request::create('/f/'.$token, 'GET', $query); $r->setUserResolver(fn () => $user); return $public($r, $token); };
$check('a private file is not seen by others', $fails(fn () => $open($photo->token)) && $fails(fn () => $open($photo->token, $sam)));
$response = $open($photo->token, $alex);
$check('its owner sees it, shown in the browser, in a sandbox', $response->getStatusCode() === 200 && $response->headers->get('Content-Type') === 'image/png' && str_contains((string) $response->headers->get('Content-Security-Policy'), 'sandbox') && str_contains((string) $response->headers->get('Cache-Control'), 'private') && ! str_contains((string) $response->headers->get('Cache-Control'), 'public'));
$html = UserFile::query()->where('name', 'page.html')->firstOrFail();
$response = $open($html->token);
$check('a web page is downloaded, never shown', $response->headers->get('Content-Type') === 'application/octet-stream' && str_starts_with((string) $response->headers->get('Content-Disposition'), 'attachment'));
$check('a public file may be kept by caches', str_contains((string) $response->headers->get('Cache-Control'), 'public'));
$check('views counted', (int) UserFile::query()->where('id', $html->id)->value('views') === 1);
$check('the 1.x file still has its link', $open(str_repeat('a', 24))->getStatusCode() === 200);

$client->share($as($alex, ['folder' => 'Vacances', 'share' => true], 'POST'));
$photo->refresh();
$check('a private file in a shared folder (or one of its folders) is seen', $hosting->inSharedFolder($photo) && $open($photo->token)->getStatusCode() === 200);
$shares = $hosting->shares($alex);
$token = basename($shares[0]['url']);
$folder = app(PublicFolderController::class);
$see = function (string $token, array $query = [], string $lang = 'fr-FR,fr') use ($folder) { $r = Request::create('/d/'.$token, 'GET', $query, [], [], ['HTTP_ACCEPT_LANGUAGE' => $lang]); $r->setUserResolver(fn () => null); return $folder($r, $token)->render(); };
$page = $see($token);
$check('the shared folder shows its files and folders, in French', str_contains($page, 'page.html') && str_contains($page, '2026') && str_contains($page, 'Dossier partagé') && str_contains($page, 'alex') && str_contains($page, 'lang="fr"'));
$check('in English for an English browser', str_contains($see($token, [], 'en-US,en'), 'Shared folder'));
$sub = $see($token, ['p' => '2026']);
$check('a folder of the shared folder opens', str_contains($sub, 'plage.png') && ! str_contains($sub, 'page.html'));
$check('nothing outside the shared folder', $fails(fn () => $see($token, ['p' => '../../etc'])) && $fails(fn () => $see(str_repeat('z', 24))));
$client->share($as($alex, ['folder' => 'Vacances', 'share' => false], 'POST'));
$check('a folder no longer shared: its link and its private files are closed', $fails(fn () => $see($token)) && $fails(fn () => $open($photo->token)));

$client->bulk($as($alex, ['action' => 'move', 'files' => [$photo->uuid], 'folder' => 'Archives'], 'POST'));
$check('moved to a folder', UserFile::query()->where('id', $photo->id)->value('folder') === 'Archives');
$client->bulk($as($sam, ['action' => 'delete', 'files' => [$photo->uuid]], 'POST'));
$check('someone else cannot delete it', UserFile::query()->where('id', $photo->id)->exists());
$path = $hosting->path($photo);
$client->bulk($as($alex, ['action' => 'delete', 'files' => [$photo->uuid]], 'POST'));
$check('deleted with its file on the disk', ! UserFile::query()->where('id', $photo->id)->exists() && ! is_file($path));

// The administration.
$admin = app(AdminFilesController::class);
$data = $admin->index(Request::create('/', 'GET'))->getData(true);
$check('admin: stats, files with their owner, users by space used', $data['stats']['count'] === 2 && $data['files']['data'][0]['owner'] !== null && $data['users']['data'][0]['username'] === 'alex' && $data['users']['data'][0]['quota'] === 3 * 1048576 && $data['users']['data'][1]['used'] === 4);
$admin->limits(Request::create('/', 'PUT', ['quota_mb' => 50]), 2);
$admin->limits(Request::create('/', 'PUT', ['quota_mb' => null]), 1);
$check('admin: the space of one user set, and set back to the default', $hosting->quota($sam) === 50 * 1048576 && $hosting->quota($alex) === 2 * 1048576);
$admin->save(Request::create('/', 'PUT', ['enabled' => false, 'public' => false, 'types' => 'media', 'quota_mb' => 4096]));
$check('admin: settings saved', ! $hosting->enabled() && $hosting->config()['quota_mb'] === 4096 && $hosting->config()['types'] === 'media');
$check('closed: the links stop working', $fails(fn () => $open($html->token)));
$admin->destroy($html->id);
$check('admin: a file removed', ! UserFile::query()->where('id', $html->id)->exists());

// The converter (ffmpeg is not needed for these).
$converter = app(FileConverter::class);
$check('converter: the arguments of ffmpeg and its progress', in_array('libx264', $converter->arguments('mp4', 'video/webm'), true) && $converter->percent('out_time_us=5000000', 10.0) === 50 && $converter->percent('frame=1', 10.0) === null);
$check('converter: started in the background by the command of the extension', str_contains((string) file_get_contents(__DIR__.'/../src/Services/FileConverter.php'), "' mi-files:convert '"));

$failed = 0;
foreach ($checks as [$name, $ok]) {
    echo ($ok ? 'ok   ' : 'FAIL '), $name, "\n";
    $failed += $ok ? 0 : 1;
}
echo $failed === 0 ? 'ALL OK ('.count($checks).")\n" : "$failed FAILED\n";
exec('rm -rf '.escapeshellarg($storage));
exit($failed === 0 ? 0 : 1);
