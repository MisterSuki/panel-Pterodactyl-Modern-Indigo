<?php
// Exercises the phpMyAdmin extension against a Pterodactyl 2.0 checkout, on an in-memory SQLite database (never a
// real one):  php tests/services.php /path/to/panel
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:'); putenv('CACHE_STORE=array'); putenv('QUEUE_CONNECTION=sync'); putenv('SESSION_DRIVER=array');
$_ENV['DB_CONNECTION'] = 'sqlite'; $_ENV['DB_DATABASE'] = ':memory:'; $_ENV['CACHE_STORE'] = 'array'; $_ENV['QUEUE_CONNECTION'] = 'sync';
$panel = $argv[1];
require $panel.'/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'ModernIndigo\\Pma\\')) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('ModernIndigo\\Pma\\'))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$app = require $panel.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false, 'app.url' => 'https://panel.monsite.fr']);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Schema};
use Illuminate\Support\Str;
use ModernIndigo\Pma\Http\Controllers\{AdminController, DatabaseController, RedeemController};
use ModernIndigo\Pma\Services\{PmaConfig, SignOn};
use Pterodactyl\Models\{Server, User};

$checks = [];
$check = function (string $name, bool $ok) use (&$checks) { $checks[] = [$name, $ok]; };

Schema::create('users', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('username'); $t->string('email'); $t->boolean('root_admin')->default(false); $t->string('password')->default(''); $t->string('language')->default('en'); $t->timestamps(); });
Schema::create('servers', function (Blueprint $t) { $t->increments('id'); $t->string('uuid'); $t->string('uuidShort'); $t->unsignedInteger('node_id')->default(1); $t->string('name'); $t->unsignedInteger('owner_id'); $t->string('status')->nullable(); $t->unsignedInteger('allocation_id')->nullable(); $t->unsignedInteger('egg_id')->nullable(); $t->timestamps(); });
foreach (['allocations', 'nodes', 'eggs'] as $table) { Schema::create($table, function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('server_id')->nullable(); $t->string('name')->nullable(); $t->timestamps(); }); }
Schema::create('subusers', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('user_id'); $t->unsignedInteger('server_id'); $t->json('permissions')->nullable(); $t->timestamps(); });
Schema::create('database_hosts', function (Blueprint $t) { $t->increments('id'); $t->string('name'); $t->string('host'); $t->integer('port'); $t->string('username')->default('root'); $t->text('password')->nullable(); $t->timestamps(); });
Schema::create('databases', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('server_id'); $t->unsignedInteger('database_host_id'); $t->string('database'); $t->string('username'); $t->string('remote')->default('%'); $t->text('password'); $t->integer('max_connections')->default(0); $t->timestamps(); });
Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->uuid('batch')->nullable(); $t->string('event'); $t->string('ip')->nullable(); $t->text('description')->nullable(); $t->string('actor_type')->nullable(); $t->unsignedBigInteger('actor_id')->nullable(); $t->unsignedInteger('api_key_id')->nullable(); $t->json('properties')->nullable(); $t->timestamp('timestamp')->useCurrent(); });
Schema::create('activity_log_subjects', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('activity_log_id'); $t->string('subject_type'); $t->unsignedBigInteger('subject_id'); });

$user = fn (string $name) => User::query()->findOrFail(DB::table('users')->insertGetId(['uuid' => (string) Str::uuid(), 'username' => $name, 'email' => $name.'@monsite.fr']));
$owner = $user('alex');
$viewer = $user('sam');
$stranger = $user('zoe');
$server = Server::query()->findOrFail(DB::table('servers')->insertGetId(['uuid' => (string) Str::uuid(), 'uuidShort' => 'abcd1234', 'name' => 'Survie', 'owner_id' => $owner->id]));
$other = Server::query()->findOrFail(DB::table('servers')->insertGetId(['uuid' => (string) Str::uuid(), 'uuidShort' => 'zzzz0000', 'name' => 'Other', 'owner_id' => $stranger->id]));
DB::table('subusers')->insert(['user_id' => $viewer->id, 'server_id' => $server->id, 'permissions' => json_encode(['database.read'])]);
DB::table('database_hosts')->insert(['name' => 'MariaDB', 'host' => '127.0.0.1', 'port' => 3306]);
$db = DB::table('databases')->insertGetId(['server_id' => $server->id, 'database_host_id' => 1, 'database' => 's1_shop', 'username' => 'u1_abc', 'password' => Crypt::encrypt('db-password-1')]);
$foreign = DB::table('databases')->insertGetId(['server_id' => $other->id, 'database_host_id' => 1, 'database' => 's2_other', 'username' => 'u2_abc', 'password' => Crypt::encrypt('db-password-2')]);

// The .env written by the installer, as on 1.x.
$env = tempnam(sys_get_temp_dir(), 'env');
file_put_contents($env, "APP_URL=https://panel.monsite.fr\nPHPMYADMIN_URL=https://panel.monsite.fr/phpmyadmin/\nPHPMYADMIN_SECRET=\"0123456789abcdefABCDEF\"\n");
app()->instance(PmaConfig::class, new PmaConfig($env));
app()->forgetInstance(SignOn::class);
$config = app(PmaConfig::class);
$check('the .env of the installer is read', $config->enabled() && $config->url() === 'https://panel.monsite.fr/phpmyadmin' && $config->secret() === '0123456789abcdefABCDEF');
$check('no .env values: no button', ! (new PmaConfig($env.'-missing'))->enabled());

$request = fn (User $u, string $method = 'GET') => tap(Request::create('/', $method), fn ($r) => $r->setUserResolver(fn () => $u));
$controller = app(DatabaseController::class);
$list = $controller->index($request($owner), $server)->getData(true);
$check('the databases of the server only, with the host', $list['enabled'] === true && $list['can_open'] === true && count($list['databases']) === 1 && $list['databases'][0]['name'] === 's1_shop' && $list['databases'][0]['host'] === 'MariaDB');
$check('a subuser who cannot see the passwords sees no button', $controller->index($request($viewer), $server)->getData(true)['can_open'] === false);
$denied = function (callable $fn): bool { try { $fn(); } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { return in_array($e->getStatusCode(), [403, 404], true); } return false; };
$check('…nor can open it', $denied(fn () => $controller->open($request($viewer, 'POST'), $server, $db)));
$check('a stranger cannot list them', $denied(fn () => $controller->index($request($stranger), $server)));
$check('a database of another server cannot be opened from this one', $denied(fn () => $controller->open($request($owner, 'POST'), $server, $foreign)));

$url = $controller->open($request($owner, 'POST'), $server, $db)->getData(true)['url'];
$check('a link to the sign-in script with a token only', preg_match('#^https://panel\.monsite\.fr/phpmyadmin/signon\.php\?token=[A-Za-z0-9]{64}$#', $url) === 1 && ! str_contains($url, 'db-password'));
$check('logged in the activity of the server', DB::table('activity_logs')->where('event', 'server:database.phpmyadmin')->exists());
$token = substr($url, strpos($url, 'token=') + 6);

$redeem = app(RedeemController::class);
$ask = fn (string $secret, string $t) => $redeem(Request::create('/api/phpmyadmin/redeem', 'POST', [], [], [], ['HTTP_X_SIGNON_SECRET' => $secret, 'CONTENT_TYPE' => 'application/json'], (string) json_encode(['token' => $t])));
$check('a wrong secret gets nothing (and the token still works)', $ask('wrong-secret-wrong-secret', $token)->getStatusCode() === 404);
$ok = $ask('0123456789abcdefABCDEF', $token);
$data = $ok->getData(true);
$check('the sign-in script gets the credentials it expects', $ok->getStatusCode() === 200 && $data === ['user' => 'u1_abc', 'password' => 'db-password-1', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 's1_shop'] && str_contains((string) $ok->headers->get('Cache-Control'), 'no-store'));
$check('a token works once', $ask('0123456789abcdefABCDEF', $token)->getStatusCode() === 404);
$check('a made-up token gets nothing', $ask('0123456789abcdefABCDEF', str_repeat('a', 64))->getStatusCode() === 404);

$status = app(AdminController::class)()->getData(true);
$check('the administration sees it installed', $status['enabled'] === true && $status['url'] === 'https://panel.monsite.fr/phpmyadmin' && ! array_key_exists('secret', $status) && str_contains($status['command'], '--phpmyadmin'));
@unlink($env);

$failed = 0;
foreach ($checks as [$name, $ok]) { echo ($ok ? 'ok   ' : 'FAIL '), $name, "\n"; $failed += $ok ? 0 : 1; }
echo $failed === 0 ? 'ALL OK ('.count($checks).")\n" : "$failed FAILED\n";
exit($failed === 0 ? 0 : 1);
