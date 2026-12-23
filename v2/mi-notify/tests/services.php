<?php
// Exercises the notifications against a Pterodactyl 2.0 checkout, on an in-memory SQLite database (never a real one):
//   php tests/services.php /path/to/panel
// Nothing talks to Wings, Discord or a push service: they are replaced by fakes.
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:'); putenv('CACHE_STORE=array'); putenv('QUEUE_CONNECTION=sync'); putenv('SESSION_DRIVER=array');
$_ENV['DB_CONNECTION'] = 'sqlite'; $_ENV['DB_DATABASE'] = ':memory:'; $_ENV['CACHE_STORE'] = 'array'; $_ENV['QUEUE_CONNECTION'] = 'sync';
$panel = $argv[1];
require $panel.'/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'ModernIndigo\\Notify\\')) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('ModernIndigo\\Notify\\'))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$app = require $panel.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false, 'app.url' => 'https://panel.monsite.fr', 'app.timezone' => 'UTC']);
app('view')->addNamespace('ext-mi-notify', __DIR__.'/../resources/views');

use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use ModernIndigo\Notify\Http\Controllers\AdminAnnouncementController;
use ModernIndigo\Notify\Http\Controllers\ServerAlertController;
use ModernIndigo\Notify\Http\Controllers\StatusPageController;
use ModernIndigo\Notify\Models\PushSubscription;
use ModernIndigo\Notify\Models\ServerAlert;
use ModernIndigo\Notify\Services\{Notifier, ServerWatcher, StatusPage, WebPush};
use Pterodactyl\Models\{Node, Server, User};

$checks = [];
$check = function (string $name, bool $ok) use (&$checks) { $checks[] = [$name, $ok]; };

// The tables of the panel, as a 1.x panel moved to 2.0 has them (with the status page settings of 1.x).
Schema::create('users', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('username'); $t->string('email'); $t->boolean('root_admin')->default(false); $t->string('password')->default(''); $t->string('language')->default('en'); $t->timestamps(); });
Schema::create('locations', function (Blueprint $t) { $t->increments('id'); $t->string('short'); $t->string('long')->nullable(); $t->timestamps(); });
Schema::create('nodes', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('name'); $t->unsignedInteger('location_id'); $t->string('fqdn')->default('node.example.test'); $t->string('scheme')->default('https'); $t->boolean('maintenance_mode')->default(false); $t->string('daemon_token_id')->default(''); $t->text('daemon_token')->nullable(); $t->integer('daemonListen')->default(8080); $t->timestamps(); });
Schema::create('servers', function (Blueprint $t) { $t->increments('id'); $t->string('uuid'); $t->string('uuidShort'); $t->unsignedInteger('node_id'); $t->string('name'); $t->unsignedInteger('owner_id'); $t->unsignedInteger('allocation_id')->nullable(); $t->string('status')->nullable(); $t->integer('memory')->default(1024); $t->integer('disk')->default(1000); $t->timestamps(); });
Schema::create('allocations', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('node_id')->default(1); $t->string('ip')->default('203.0.113.42'); $t->text('ip_alias')->nullable(); $t->integer('port')->default(25565); $t->unsignedInteger('server_id')->nullable(); $t->timestamps(); });
Schema::create('subusers', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('user_id'); $t->unsignedInteger('server_id'); $t->json('permissions')->nullable(); $t->timestamps(); });
Schema::create('settings', function (Blueprint $t) { $t->increments('id'); $t->string('key')->unique(); $t->text('value'); });
Schema::create('extension_settings', function (Blueprint $t) { $t->increments('id'); $t->string('extension'); $t->string('key'); $t->string('scope')->default('global'); foreach (['user', 'server', 'node', 'egg', 'location', 'mount', 'database_host'] as $s) { $t->unsignedInteger($s.'_id')->nullable(); } $t->boolean('is_secret')->default(false); $t->text('value')->nullable(); $t->timestamps(); $t->unique(['extension', 'scope', 'key']); });
Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->uuid('batch')->nullable(); $t->string('event'); $t->string('ip')->nullable(); $t->text('description')->nullable(); $t->string('actor_type')->nullable(); $t->unsignedBigInteger('actor_id')->nullable(); $t->unsignedInteger('api_key_id')->nullable(); $t->json('properties')->nullable(); $t->timestamp('timestamp')->useCurrent(); });
Schema::create('activity_log_subjects', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('activity_log_id'); $t->string('subject_type'); $t->unsignedBigInteger('subject_id'); });
DB::table('settings')->insert([['key' => 'status:enabled', 'value' => '0'], ['key' => 'status:title', 'value' => 'Statut 1.x'], ['key' => 'status:show_vps', 'value' => '0']]);

foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) {
    (require $file)->up();
}
$check('tables made', Schema::hasTable('panel_notifications') && Schema::hasColumn('panel_notification_reads', 'hidden_at') && Schema::hasTable('proxmox_node_samples'));
$check('1.x settings of the status page taken', app(StatusPage::class)->title() === 'Statut 1.x' && ! app(StatusPage::class)->showVps() && ! app(StatusPage::class)->enabled());

$now = now();
DB::table('locations')->insert(['id' => 1, 'short' => 'fr', 'long' => 'France', 'created_at' => $now, 'updated_at' => $now]);
DB::table('users')->insert([
    ['id' => 1, 'username' => 'alex', 'email' => 'alex@monsite.fr', 'language' => 'fr', 'root_admin' => false, 'created_at' => $now->copy()->subDay()],
    ['id' => 2, 'username' => 'sam', 'email' => 'sam@monsite.fr', 'language' => 'en', 'root_admin' => false, 'created_at' => $now->copy()->subDay()],
    ['id' => 3, 'username' => 'root', 'email' => 'root@monsite.fr', 'language' => 'en', 'root_admin' => true, 'created_at' => $now->copy()->subDay()],
    ['id' => 4, 'username' => 'eve', 'email' => 'eve@monsite.fr', 'language' => 'en', 'root_admin' => false, 'created_at' => $now->copy()->subDay()],
]);
$nodeId = DB::table('nodes')->insertGetId(['name' => 'node1', 'location_id' => 1, 'created_at' => $now, 'updated_at' => $now]);
$uuid = (string) Str::uuid();
$serverId = DB::table('servers')->insertGetId(['uuid' => $uuid, 'uuidShort' => substr($uuid, 0, 8), 'node_id' => $nodeId, 'name' => 'Survie', 'owner_id' => 1, 'created_at' => $now, 'updated_at' => $now]);
DB::table('subusers')->insert(['user_id' => 2, 'server_id' => $serverId, 'permissions' => '[]', 'created_at' => $now, 'updated_at' => $now]);
$owner = User::query()->findOrFail(1); $friend = User::query()->findOrFail(2); $admin = User::query()->findOrFail(3); $stranger = User::query()->findOrFail(4);
$server = Server::query()->findOrFail($serverId);
$node = Node::query()->findOrFail($nodeId);

// The bell.
$notifier = app(Notifier::class);
$notifier->textToServer($server, 'crash', ['name' => 'Survie'], 'danger', '/server/x');
$bellOwner = $notifier->forUser($owner);
$bellFriend = $notifier->forUser($friend);
$check('alert in the bell of the owner, in French', $bellOwner['unread'] === 1 && str_contains($bellOwner['data'][0]['title'], 'arrêté de façon inattendue'));
$check('alert in the bell of the subuser, in English', $bellFriend['unread'] === 1 && str_contains($bellFriend['data'][0]['title'], 'stopped unexpectedly'));
$notifier->broadcast('maintenance', 'Maintenance ce soir', 'De 22h à 23h', null, true);
$check('announcement for everybody', $notifier->forUser($admin)['unread'] === 1 && $notifier->forUser($owner)['unread'] === 2);
$notifier->markRead($owner);
$check('read', $notifier->forUser($owner)['unread'] === 0 && count($notifier->forUser($owner)['data']) === 2);
$notifier->hide($owner, [$notifier->forUser($owner)['data'][0]['id']]);
$check('removed from one bell only', count($notifier->forUser($owner)['data']) === 1 && count($notifier->forUser($admin)['data']) === 1);

// The watch of the servers.
DB::table('panel_notifications')->delete();
Http::fake(['discord.com/*' => Http::response(['id' => '1'], 200), 'push.example.test/*' => Http::sequence()->push('', 201)->push('', 410), '*' => Http::response('', 201)]);
$alert = ServerAlert::query()->create(['server_id' => $serverId, 'events' => json_encode(['crash' => true, 'start' => true, 'stop' => false, 'memory' => true, 'disk' => true, 'site' => true, 'bell' => true, 'dm' => false])]);
$alert->setWebhookUrl('https://discord.com/api/webhooks/123456789/abcdefghijklmnopqrstuvwxyz');
$alert->save();
$watcher = app(ServerWatcher::class);
$state = ['state' => 'running', 'memory' => 100 << 20, 'memory_limit' => 1024 << 20, 'disk' => 10 << 20, 'uptime' => 100000];
$watcher->fakeStates(function () use (&$state, $uuid) { return [$uuid => $state]; });
$watcher->run(true);
$check('first look: nothing sent', DB::table('panel_notifications')->count() === 0 && DB::table('node_status_samples')->where('online', true)->count() === 1);
$state['state'] = 'offline';
$watcher->run(false);
cache()->put('mi-notify:offline:'.$uuid, time() - 60, 900);
$watcher->run(false);
$check('crash sent to the bell of both', DB::table('panel_notifications')->where('kind', 'danger')->count() === 2);
$check('crash sent to Discord', Http::recorded(fn ($request) => str_contains($request->url(), 'discord.com/api/webhooks/123456789'))->count() === 1);
$state = ['state' => 'running', 'memory' => 1000 << 20, 'memory_limit' => 1024 << 20, 'disk' => 10 << 20, 'uptime' => 1000];
$watcher->run(false);
$check('start sent', DB::table('panel_notifications')->where('kind', 'success')->count() === 2);
$check('memory almost full sent', DB::table('panel_notifications')->where('title', 'like', '%mémoire%')->count() === 1);
$watcher->run(false);
$check('memory sent once', DB::table('panel_notifications')->where('title', 'like', '%mémoire%')->count() === 1);
$before = DB::table('panel_notifications')->count();
$watcher->powerAction($server, 'stop', 'alex');
$state['state'] = 'offline';
$watcher->run(false);
cache()->put('mi-notify:offline:'.$uuid, time() - 60, 900);
$watcher->run(false);
$check('a stop asked from the panel is no crash (and "stop" is off)', DB::table('panel_notifications')->count() === $before);
$watcher->fakeStates(function () { throw new RuntimeException('down'); });
$watcher->run(true);
$check('node that does not answer noted', DB::table('node_status_samples')->where('online', false)->count() === 1);

// Phone notifications.
$push = app(WebPush::class);
$key = $push->publicKey();
$check('keys of the panel made and kept', strlen(WebPush::base64UrlDecode($key)) === 65 && $push->publicKey() === $key);
$device = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$point = WebPush::point((array) openssl_pkey_get_details($device)['ec']);
PushSubscription::query()->create(['user_id' => $owner->id, 'endpoint' => 'https://push.example.test/abc', 'endpoint_hash' => hash('sha256', 'https://push.example.test/abc'), 'p256dh' => WebPush::base64UrlEncode($point), 'auth' => WebPush::base64UrlEncode(random_bytes(16))]);
$check('sent to the device', $push->toUser($owner->id, 'Test', 'Body', '/', 'info') === 1);
$sent = Http::recorded(fn ($request) => str_contains($request->url(), 'push.example.test'))->first()[0] ?? null;
$check('encrypted and signed', $sent !== null && $sent->header('Content-Encoding') === ['aes128gcm'] && str_starts_with($sent->header('Authorization')[0], 'vapid t='));
$push->toUser($owner->id, 'Test', 'Body', '/', 'info');
$check('device gone: forgotten', PushSubscription::query()->count() === 0);

// The alerts of a server, from its page.
$request = fn (User $user, array $data = []) => tap(Request::create('/', 'PUT', $data), fn ($r) => $r->setUserResolver(fn () => $user));
app('request')->setUserResolver(fn () => $owner);
$controller = app(ServerAlertController::class);
try {
    $controller->update($request($owner, ['events' => ['crash' => true], 'webhook' => 'https://example.test/hook']), $server);
    $check('only Discord webhooks', false);
} catch (ValidationException) {
    $check('only Discord webhooks', true);
}
$shown = json_decode($controller->update($request($owner, ['events' => ['crash' => true, 'bell' => true], 'keep_webhook' => true]), $server)->getContent(), true);
$check('saved, webhook kept', $shown['webhook'] === true && $shown['events']['crash'] === true && $shown['events']['start'] === false);
try {
    $controller->show($request($stranger), $server);
    $check('a stranger cannot see the alerts', false);
} catch (Symfony\Component\HttpKernel\Exception\HttpException $exception) {
    $check('a stranger cannot see the alerts', $exception->getStatusCode() === 403);
}

// Announcements, maintenances, status page.
$adminController = app(AdminAnnouncementController::class);
$adminController->store(Request::create('/', 'POST', ['kind' => 'update', 'title' => 'Nouvelle version', 'public' => true]));
try {
    $adminController->storeMaintenance(Request::create('/', 'POST', ['title' => 'x', 'starts_at' => '2030-01-02 10:00', 'ends_at' => '2030-01-02 09:00', 'components' => ['panel']]));
    $check('maintenance that ends before it starts refused', false);
} catch (ValidationException) {
    $check('maintenance that ends before it starts refused', true);
}
$adminController->storeMaintenance(Request::create('/', 'POST', ['title' => 'Migration node1', 'starts_at' => now()->subMinutes(5)->format('Y-m-d H:i'), 'ends_at' => now()->addHour()->format('Y-m-d H:i'), 'components' => ['node:'.$nodeId], 'notify' => true]));
$index = json_decode($adminController->index()->getContent(), true);
$check('maintenance running', $index['maintenances'][0]['state'] === 'active' && isset($index['components']['node:'.$nodeId]));
$check('maintenance told in the bell', DB::table('panel_notifications')->where('kind', 'maintenance')->where('title', 'Migration node1')->exists());
$adminController->saveStatus(Request::create('/', 'PUT', ['enabled' => true, 'title' => 'Statut Suki', 'show_nodes' => true, 'show_vps' => true]));
$check('status page saved', app(StatusPage::class)->enabled() && app(StatusPage::class)->title() === 'Statut Suki');
$built = app(StatusPage::class)->build();
$check('status: node in maintenance, page in maintenance', $built['state'] === 'maintenance' && $built['nodes'][0]['maintenance'] === true);
$page = app(StatusPageController::class)(tap(Request::create('/status', 'GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9']), fn ($r) => $r->setUserResolver(fn () => null)))->render();
$check('status page in French for a French browser', str_contains($page, 'Maintenance en cours') && str_contains($page, 'Statut Suki') && str_contains($page, 'Nouvelle version') && str_contains($page, 'lang="fr"'));
$page = app(StatusPageController::class)(tap(Request::create('/status', 'GET', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => 'en-US']), fn ($r) => $r->setUserResolver(fn () => null)))->render();
$check('status page in English otherwise', str_contains($page, 'Maintenance in progress') && str_contains($page, 'Sign in'));
$adminController->saveStatus(Request::create('/', 'PUT', ['enabled' => false, 'title' => '', 'show_nodes' => true, 'show_vps' => true]));
try {
    app(StatusPageController::class)(Request::create('/status'));
    $check('closed status page: 404', false);
} catch (Symfony\Component\HttpKernel\Exception\HttpException $exception) {
    $check('closed status page: 404', $exception->getStatusCode() === 404);
}

$failed = 0;
foreach ($checks as [$name, $ok]) {
    echo ($ok ? 'ok   ' : 'FAIL '), $name, "\n";
    $failed += $ok ? 0 : 1;
}
exit($failed > 0 ? 1 : 0);
