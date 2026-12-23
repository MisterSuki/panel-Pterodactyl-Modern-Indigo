<?php
// Exercises the games extension against a Pterodactyl 2.0 checkout, on an in-memory SQLite database (never a real one):
//   php tests/services.php /path/to/panel
// Nothing talks to Wings or to a game: the states of the servers, the backups and the player counts are fakes.
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:'); putenv('CACHE_STORE=array'); putenv('QUEUE_CONNECTION=sync'); putenv('SESSION_DRIVER=array');
$_ENV['DB_CONNECTION'] = 'sqlite'; $_ENV['DB_DATABASE'] = ':memory:'; $_ENV['CACHE_STORE'] = 'array'; $_ENV['QUEUE_CONNECTION'] = 'sync';
$panel = $argv[1];
require $panel.'/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'ModernIndigo\\Game\\')) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('ModernIndigo\\Game\\'))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$app = require $panel.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false, 'app.url' => 'https://panel.monsite.fr', 'app.timezone' => 'UTC']);

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ModernIndigo\Game\Http\Controllers\BackupPlanController;
use ModernIndigo\Game\Http\Controllers\GameController;
use ModernIndigo\Game\Models\BackupPlan;
use ModernIndigo\Game\Services\{AutoBackups, FiveMStatus, MinecraftPing, PlayerCounter, Sampler, SourceQuery};
use Pterodactyl\Contracts\Backups\{DeletesBackups, InitiatesBackups};
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Service\Backup\TooManyBackupsException;
use Pterodactyl\Models\{Backup, Node, Server, User};

$checks = [];
$check = function (string $name, bool $ok) use (&$checks) { $checks[] = [$name, $ok]; };

Schema::create('users', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('username'); $t->string('email'); $t->boolean('root_admin')->default(false); $t->string('password')->default(''); $t->string('language')->default('en'); $t->timestamps(); });
Schema::create('locations', function (Blueprint $t) { $t->increments('id'); $t->string('short'); $t->string('long')->nullable(); $t->timestamps(); });
Schema::create('nodes', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('name'); $t->unsignedInteger('location_id')->default(1); $t->string('fqdn')->default('node.example.test'); $t->string('scheme')->default('https'); $t->boolean('maintenance_mode')->default(false); $t->string('daemon_token_id')->default(''); $t->text('daemon_token')->nullable(); $t->integer('daemonListen')->default(8080); $t->timestamps(); });
Schema::create('eggs', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('name'); $t->json('features')->nullable(); $t->unsignedInteger('config_from')->nullable(); $t->text('startup')->nullable(); $t->timestamps(); });
Schema::create('egg_variables', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('egg_id'); $t->string('name')->default(''); $t->string('env_variable'); $t->text('default_value')->nullable(); $t->timestamps(); });
Schema::create('server_variables', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('server_id'); $t->unsignedInteger('variable_id'); $t->text('variable_value')->nullable(); $t->timestamps(); });
Schema::create('servers', function (Blueprint $t) { $t->increments('id'); $t->string('uuid'); $t->string('uuidShort'); $t->unsignedInteger('node_id')->default(1); $t->unsignedInteger('egg_id')->nullable(); $t->string('name'); $t->unsignedInteger('owner_id'); $t->unsignedInteger('allocation_id')->nullable(); $t->string('status')->nullable(); $t->string('image')->default('ghcr.io/pterodactyl/yolks:java_21'); $t->text('startup')->nullable(); $t->integer('memory')->default(1024); $t->integer('disk')->default(1000); $t->integer('cpu')->default(200); $t->integer('backup_limit')->default(3); $t->timestamps(); });
Schema::create('allocations', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('node_id')->default(1); $t->string('ip')->default('203.0.113.42'); $t->text('ip_alias')->nullable(); $t->integer('port')->default(25565); $t->unsignedInteger('server_id')->nullable(); $t->timestamps(); });
Schema::create('server_transfers', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('server_id'); $t->boolean('successful')->nullable(); $t->timestamps(); });
Schema::create('subusers', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('user_id'); $t->unsignedInteger('server_id'); $t->json('permissions')->nullable(); $t->timestamps(); });
Schema::create('backups', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('server_id'); $t->string('uuid'); $t->string('upload_id')->nullable(); $t->boolean('is_successful')->default(false); $t->boolean('is_locked')->default(false); $t->string('name'); $t->json('ignored_files')->nullable(); $t->string('disk')->default('wings'); $t->string('checksum')->nullable(); $t->unsignedBigInteger('bytes')->default(0); $t->timestamp('completed_at')->nullable(); $t->timestamps(); $t->softDeletes(); });
Schema::create('settings', function (Blueprint $t) { $t->increments('id'); $t->string('key')->unique(); $t->text('value'); });
Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->uuid('batch')->nullable(); $t->string('event'); $t->string('ip')->nullable(); $t->text('description')->nullable(); $t->string('actor_type')->nullable(); $t->unsignedBigInteger('actor_id')->nullable(); $t->unsignedInteger('api_key_id')->nullable(); $t->json('properties')->nullable(); $t->timestamp('timestamp')->useCurrent(); });
Schema::create('activity_log_subjects', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('activity_log_id'); $t->string('subject_type'); $t->unsignedBigInteger('subject_id'); });

// A 1.x panel already has the samples: they are kept.
Schema::create('server_player_samples', function (Blueprint $t) { $t->bigIncrements('id'); $t->unsignedInteger('server_id'); $t->unsignedSmallInteger('players'); $t->unsignedSmallInteger('max_players')->nullable(); $t->timestamp('created_at')->nullable(); });
DB::table('server_player_samples')->insert(['server_id' => 1, 'players' => 7, 'max_players' => 20, 'created_at' => now()->subHours(2)]);
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) { (require $file)->up(); }
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) { (require $file)->up(); }
$check('tables made, the 1.x samples kept', Schema::hasTable('server_resource_samples') && Schema::hasTable('server_backup_plans') && DB::table('server_player_samples')->count() === 1);

DB::table('locations')->insert(['short' => 'fr']);
DB::table('nodes')->insert(['uuid' => (string) Str::uuid(), 'name' => 'Node', 'location_id' => 1]);
$node = Node::query()->firstOrFail();
$make = fn (array $a) => User::query()->findOrFail(DB::table('users')->insertGetId(array_merge(['uuid' => (string) Str::uuid(), 'password' => 'x'], $a)));
$newServer = fn (array $a) => Server::query()->findOrFail(DB::table('servers')->insertGetId(array_merge(['uuid' => (string) Str::uuid()], $a)));
$owner = $make(['username' => 'alex', 'email' => 'alex@monsite.fr']);
$helper = $make(['username' => 'sam', 'email' => 'sam@monsite.fr']);
$stranger = $make(['username' => 'zoe', 'email' => 'zoe@monsite.fr']);
$egg = DB::table('eggs')->insertGetId(['name' => 'Paper', 'features' => json_encode(['eula', 'java_version'])]);
$fiveEgg = DB::table('eggs')->insertGetId(['name' => 'FiveM', 'startup' => '$(pwd)/alpine/opt/cfx-server/ld-musl-x86_64.so.1 +set citizen_dir']);
$webEgg = DB::table('eggs')->insertGetId(['name' => 'Nginx', 'features' => json_encode(['web'])]);
$server = $newServer(['uuidShort' => 'abcd1234', 'node_id' => $node->id, 'egg_id' => $egg, 'name' => 'Survie', 'owner_id' => $owner->id]);
$alloc = DB::table('allocations')->insertGetId(['node_id' => $node->id, 'ip' => '203.0.113.42', 'port' => 25565, 'server_id' => $server->id]);
$server->forceFill(['allocation_id' => $alloc])->save();
$stopped = $newServer(['uuidShort' => 'efgh5678', 'node_id' => $node->id, 'egg_id' => $egg, 'name' => 'Off', 'owner_id' => $owner->id]);
$five = $newServer(['uuidShort' => 'five0000', 'node_id' => $node->id, 'egg_id' => $fiveEgg, 'name' => 'RP', 'owner_id' => $owner->id, 'image' => 'ghcr.io/pterodactyl/yolks:debian']);
$falloc = DB::table('allocations')->insertGetId(['node_id' => $node->id, 'ip' => '203.0.113.42', 'port' => 30120, 'server_id' => $five->id]);
$five->forceFill(['allocation_id' => $falloc])->save();
$site = $newServer(['uuidShort' => 'site0000', 'node_id' => $node->id, 'egg_id' => $webEgg, 'name' => 'Site', 'owner_id' => $owner->id]);
$salloc = DB::table('allocations')->insertGetId(['node_id' => $node->id, 'ip' => '203.0.113.42', 'port' => 8080, 'server_id' => $site->id]);
$site->forceFill(['allocation_id' => $salloc])->save();
DB::table('subusers')->insert(['user_id' => $helper->id, 'server_id' => $server->id, 'permissions' => json_encode(['websocket.connect', 'backup.read'])]);

// ---- Who sees what.
$request = fn (User $user, string $method = 'GET', array $data = []) => tap(Request::create('/', $method, $data), fn ($r) => $r->setUserResolver(fn () => $user));
$game = app(GameController::class);
$denied = function (callable $fn): bool { try { $fn(); } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode() === 403; } return false; };
$check('a stranger cannot see the statistics', $denied(fn () => $game->players($request($stranger), $server)));
$check('a subuser with the console sees them', ! $denied(fn () => $game->players($request($helper), $server)));
$plans = app(BackupPlanController::class);
$check('a subuser without backup.create cannot set up automatic backups', $denied(fn () => $plans->update($request($helper, 'PUT', ['frequency' => '24h', 'keep' => 2]), $server)));
$check('…but can see them', ! $denied(fn () => $plans->show($request($helper), $server)));

// ---- The kind of server.
$fivem = app(FiveMStatus::class);
$check('a FiveM server is told apart', $fivem->isFiveM($fivem->prepare($five)) && ! $fivem->isFiveM($fivem->prepare($server)));
$counter = app(PlayerCounter::class);
$check('a website has no players (nothing asked)', $counter->count($site) === null);
$check('a stopped game is not asked twice: the "no answer" is kept', (function () use ($counter, $server) { app(CacheRepository::class)->put('players-method:'.$server->uuid, 'none', 60); $t = microtime(true); $none = $counter->count($server); return $none === null && microtime(true) - $t < 0.2; })());

// ---- The samples, every five minutes.
$fakeCounter = new class(app(CacheRepository::class), app(SourceQuery::class), app(MinecraftPing::class), $fivem) extends PlayerCounter {
    public function count(Server $server): ?array { return $server->name === 'Survie' ? ['players' => 4, 'max_players' => 20, 'via' => 'minecraft'] : null; }
};
$states = fn (Node $n) => [
    $server->uuid => ['state' => 'running', 'cpu' => 37.5, 'memory' => 512 * 1048576, 'disk' => 2048 * 1048576],
    $stopped->uuid => ['state' => 'offline', 'cpu' => 0.0, 'memory' => 0, 'disk' => 100 * 1048576],
];
$sampler = new Sampler($fakeCounter, $states);
$written = $sampler->run();
$row = DB::table('server_resource_samples')->where('server_id', $server->id)->first();
$check('only running servers are written, in MB and tenths of a percent', $written['servers'] === 1 && $row !== null && (int) $row->cpu === 375 && (int) $row->memory === 512 && (int) $row->disk === 2048);
$check('the players are written with them', $written['players'] === 1 && DB::table('server_player_samples')->where('server_id', $server->id)->where('players', 4)->exists());
$again = $sampler->run();
$check('at most one player count every 5 minutes', $again['players'] === 0);
DB::table('server_player_samples')->insert(['server_id' => $server->id, 'players' => 1, 'max_players' => 20, 'created_at' => now()->subDays(40)]);
$sampler->prune();
$check('older than 31 days: removed', DB::table('server_player_samples')->where('created_at', '<', now()->subDays(31))->count() === 0);
$check('a node that does not answer stops nothing', (new Sampler($fakeCounter, fn () => throw new RuntimeException('down')))->run()['servers'] === 0);

// ---- The statistics.
DB::table('server_player_samples')->insert([
    ['server_id' => $server->id, 'players' => 10, 'max_players' => 20, 'created_at' => now()->subHours(3)],
    ['server_id' => $server->id, 'players' => 2, 'max_players' => 20, 'created_at' => now()->subDays(3)],
]);
$day = $game->players($request($owner), $server)->getData(true);
$check('players over a day: peak, average, slots of 15 minutes', $day['peak'] === 10 && $day['samples'] === 3 && abs($day['average'] - 7) < 0.01 && count($day['points']) >= 96 && $day['max_players'] === 20);
$week = $game->players(tap($request($owner), fn ($r) => $r->query->set('range', '7d')), $server)->getData(true);
$check('over a week, with the busy hours', $week['range'] === '7d' && $week['samples'] === 4 && count($week['hours']) === 24);
$res = $game->resources($request($owner), $server)->getData(true);
$check('resources: processor, memory, disk and limits', $res['cpu']['average'] == 37.5 && $res['memory']['peak'] === 512 && $res['disk'] === ['used' => 2048, 'limit' => 1000] && $res['cpu']['limit'] === 200 && $res['uptime'] > 0);

// ---- Automatic backups.
$made = [];
$fail = null;
$initiator = function () use (&$made, &$fail) {
    return new class($made, $fail) implements InitiatesBackups {
        private bool $locked = false;
        private array $ignored = [];
        public function __construct(private array &$made, private mixed &$fail) {}
        public function setIsLocked(bool $isLocked): self { $this->locked = $isLocked; return $this; }
        public function setIgnoredFiles(?array $ignored): self { $this->ignored = $ignored ?? []; return $this; }
        public function initiate(Server $server, ?string $name = null, bool $override = false): Backup
        {
            if ($this->fail) { throw $this->fail; }
            $this->made[] = [$name, $this->ignored, $override];
            return Backup::query()->findOrFail(DB::table('backups')->insertGetId(['server_id' => $server->id, 'uuid' => (string) Str::uuid(), 'name' => (string) $name, 'is_successful' => true, 'is_locked' => $this->locked, 'ignored_files' => json_encode($this->ignored), 'completed_at' => now(), 'created_at' => now()]));
        }
    };
};
$deleted = [];
$deleter = new class($deleted) implements DeletesBackups {
    public function __construct(private array &$deleted) {}
    public function delete(Backup $backup): void { $this->deleted[] = $backup->name; $backup->forceDelete(); }
};
$auto = new AutoBackups($deleter, $initiator);
app()->instance(AutoBackups::class, $auto);
$plans = app(BackupPlanController::class);
Carbon::setTestNow(Carbon::parse('2026-12-28 10:20:00'));
$saved = $plans->update($request($owner, 'PUT', ['frequency' => '24h', 'hour' => 4, 'keep' => 9, 'ignored' => "logs/\n\n  cache  "]), $server)->getData(true)['plan'];
$check('saved: kept number brought down to the limit, first run at the chosen hour', $saved['keep'] === 3 && $saved['next_run_at'] === Carbon::parse('2026-12-29 04:00:00')->toIso8601String() && $saved['frequency'] === '24h');
$check('the change is in the activity of the server', DB::table('activity_logs')->where('event', 'server:backup.auto-update')->exists());
$plan = BackupPlan::forServer($server);
$plans->update($request($owner, 'PUT', ['frequency' => '24h', 'hour' => 4, 'keep' => 2, 'ignored' => "logs/\n\n  cache  "]), $server);
$check('changing only the number kept does not move the next backup', BackupPlan::forServer($server)?->next_run_at?->equalTo($plan->next_run_at) === true);
Backup::query()->findOrFail(DB::table('backups')->insertGetId(['server_id' => $server->id, 'uuid' => (string) Str::uuid(), 'name' => 'Before the update', 'is_successful' => true, 'completed_at' => now()->subDays(5), 'created_at' => now()->subDays(5)]));

$run = function (string $at) use ($auto) { Carbon::setTestNow(Carbon::parse($at)); return $auto->runDue(null, true); };
$first = $run('2026-12-29 04:00:30');
$check('due: made, with the ignored files, never overriding', $first['started'] === 1 && count($made) === 1 && $made[0][0] === 'Automatic backup 2026-12-29 04:00' && $made[0][1] === ['logs/', 'cache'] && $made[0][2] === false);
$check('next one the day after at the same hour', BackupPlan::forServer($server)?->next_run_at?->toDateTimeString() === '2026-12-30 04:00:00');
$run('2026-12-30 04:00:10');
$run('2026-12-31 04:00:10');
$names = Backup::query()->where('server_id', $server->id)->orderBy('id')->pluck('name')->all();
$check('the limit of 3 reached: the oldest automatic one made room, the one made by hand stayed', in_array('Before the update', $names, true) && ! in_array('Automatic backup 2026-12-29 04:00', $names, true) && count($names) === 3);
Backup::query()->where('name', 'Automatic backup 2026-12-30 04:00')->update(['is_locked' => true]);
Backup::query()->where('name', 'Automatic backup 2026-12-31 04:00')->update(['is_locked' => true]);
$blocked = $run('2027-01-01 04:00:10');
$check('nothing left to remove: the limit is told, nothing made by hand deleted', $blocked['failed'] === 1 && str_contains((string) BackupPlan::forServer($server)?->last_error, 'backup limit') && Backup::query()->where('name', 'Before the update')->exists());
Backup::query()->update(['is_locked' => false]);
$fail = new DaemonConnectionException(new GuzzleHttp\Exception\ConnectException('down', new GuzzleHttp\Psr7\Request('GET', '/')));
$plan = BackupPlan::forServer($server);
$plan->update(['next_run_at' => Carbon::parse('2027-01-02 04:00:00')]);
$down = $run('2027-01-02 04:00:10');
$check('the node down: tried again in 15 minutes', $down['failed'] === 1 && BackupPlan::forServer($server)?->next_run_at?->toDateTimeString() === '2027-01-02 04:15:10');
$fail = null;
$server->forceFill(['status' => 'suspended'])->save();
$skip = $run('2027-01-02 04:15:10');
$check('a suspended server is skipped, not counted as a failure', $skip === ['started' => 0, 'failed' => 0] && BackupPlan::forServer($server)?->next_run_at?->toDateTimeString() === '2027-01-03 04:00:00');
$server->forceFill(['status' => null])->save();
$plans->update($request($owner, 'PUT', ['frequency' => '24h', 'hour' => 4, 'keep' => 1]), $server);
DB::table('backups')->insert(['server_id' => $server->id, 'uuid' => (string) Str::uuid(), 'name' => 'Automatic backup 2027-01-03 04:00', 'is_successful' => true, 'completed_at' => now(), 'created_at' => now()->addDay()]);
$pruned = $auto->prune($server, BackupPlan::forServer($server));
$check('keeping 1: the extra automatic ones removed, the one by hand kept', $pruned === 1 && Backup::query()->where('name', 'Automatic backup 2027-01-03 04:00')->exists() && Backup::query()->where('name', 'like', 'Automatic backup%')->count() === 1 && Backup::query()->where('name', 'Before the update')->exists());
$server->forceFill(['backup_limit' => 0])->save();
try { $auto->save($server, ['frequency' => '24h', 'keep' => 1]); $check('no backups allowed: refused', false); } catch (DisplayException) { $check('no backups allowed: refused', true); }
$server->forceFill(['backup_limit' => 3])->save();
$plans->destroy($request($owner, 'DELETE'), $server);
$check('removed', BackupPlan::forServer($server) === null);
Carbon::setTestNow();

$failed = 0;
foreach ($checks as [$name, $ok]) { echo ($ok ? 'ok   ' : 'FAIL '), $name, "\n"; $failed += $ok ? 0 : 1; }
echo $failed === 0 ? 'ALL OK ('.count($checks).")\n" : "$failed FAILED\n";
exit($failed === 0 ? 0 : 1);
