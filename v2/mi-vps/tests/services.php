<?php
// Exercises the VPS services against a Pterodactyl 2.0 checkout, on an in-memory SQLite database (never a real one):
//   php tests/services.php /path/to/panel
// Nothing reaches Proxmox: its API is replaced by a fake.
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:'); putenv('CACHE_STORE=array'); putenv('QUEUE_CONNECTION=sync'); putenv('SESSION_DRIVER=array');
$_ENV['DB_CONNECTION'] = 'sqlite'; $_ENV['DB_DATABASE'] = ':memory:'; $_ENV['CACHE_STORE'] = 'array'; $_ENV['QUEUE_CONNECTION'] = 'sync';
$panel = $argv[1];
require $panel.'/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'ModernIndigo\\Vps\\')) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('ModernIndigo\\Vps\\'))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$app = require $panel.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false]);
app('translator')->addNamespace('ext-mi-vps', __DIR__.'/../resources/lang');

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use ModernIndigo\Vps\Jobs\VmJob;
use ModernIndigo\Vps\Models\{Host, Ip, Vm, VmUser};
use ModernIndigo\Vps\Services\{MiniVps, ProxmoxProvisioner, ProxmoxService};
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;

$fails = 0; $passes = 0;
function check(string $label, bool $ok): void { global $fails, $passes; if ($ok) { $passes++; } else { $fails++; echo "FAIL $label\n"; } }
function refused(string $label, callable $call, string $key): void {
    try { $call(); check($label, false); } catch (DisplayException $e) { check($label, str_starts_with($e->getMessage(), (string) strtok(trans('ext-mi-vps::messages.errors.'.$key), ':(').'') ); }
}

// ---- a 1.x panel with a host, a VPS, an address and a sub-user ----
Schema::create('users', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('username'); $t->string('email'); $t->boolean('root_admin')->default(false); $t->string('password')->default(''); $t->string('language')->default('en'); $t->timestamps(); });
Schema::create('eggs', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('author')->default('x'); $t->string('name'); $t->json('features')->nullable(); $t->unsignedInteger('config_from')->nullable(); $t->timestamps(); });
Schema::create('servers', function (Blueprint $t) { $t->increments('id'); $t->string('uuid'); $t->string('uuidShort'); $t->string('name'); $t->unsignedInteger('owner_id'); $t->unsignedInteger('egg_id'); $t->unsignedInteger('allocation_id')->nullable(); $t->unsignedInteger('node_id')->default(1); $t->string('status')->nullable(); $t->timestamps(); });
Schema::create('allocations', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('node_id')->default(1); $t->string('ip')->default('203.0.113.42'); $t->text('ip_alias')->nullable(); $t->integer('port')->default(25565); $t->unsignedInteger('server_id')->nullable(); $t->timestamps(); });
Schema::create('subusers', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('user_id'); $t->unsignedInteger('server_id'); $t->json('permissions')->nullable(); $t->timestamps(); });
Schema::create('proxmox_hosts', function (Blueprint $t) { $t->increments('id'); $t->string('name', 80); $t->string('url', 191); $t->string('token_id', 191); $t->text('token_secret'); $t->boolean('verify_tls')->default(false); $t->timestamps(); });
Schema::create('proxmox_vms', function (Blueprint $t) { $t->increments('id'); $t->char('uuid', 36)->unique(); $t->unsignedInteger('host_id'); $t->string('node', 64); $t->unsignedInteger('vmid'); $t->unsignedInteger('user_id'); $t->string('name', 100); $t->string('state', 20)->default('ready'); $t->string('task', 191)->nullable(); $t->text('error')->nullable(); $t->unsignedTinyInteger('attempts')->default(0); $t->text('spec')->nullable(); $t->text('password')->nullable(); $t->timestamps(); });

DB::table('users')->insert([
    ['id' => 1, 'username' => 'alex', 'email' => 'alex@monsite.fr'],
    ['id' => 2, 'username' => 'sam', 'email' => 'sam@monsite.fr'],
    ['id' => 3, 'username' => 'lou', 'email' => 'lou@monsite.fr'],
]);
DB::table('proxmox_hosts')->insert(['id' => 1, 'name' => 'PVE', 'url' => 'https://pve.monsite.fr:8006', 'token_id' => 'root@pam!panel', 'token_secret' => Crypt::encryptString('pve-secret')]);
DB::table('proxmox_vms')->insert(['id' => 7, 'uuid' => '11111111-1111-4111-8111-111111111111', 'host_id' => 1, 'node' => 'pve1', 'vmid' => 100, 'user_id' => 1, 'name' => 'Old VPS', 'state' => 'ready']);

// ---- the migration of the extension ----
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) { (require $file)->up(); }
check('tables made', Schema::hasTable('proxmox_ips') && Schema::hasTable('proxmox_vm_users'));
check('1.x VPS kept', Vm::query()->find(7)?->name === 'Old VPS');
(require glob(__DIR__.'/../database/migrations/*.php')[0])->up();
check('migration runs twice safely', Vm::query()->count() === 1);

$alex = User::query()->findOrFail(1); $sam = User::query()->findOrFail(2); $lou = User::query()->findOrFail(3);
$old = Vm::query()->findOrFail(7);
VmUser::query()->create(['vm_id' => 7, 'user_id' => 2, 'permissions' => ['power']]);
check('owner has every right', $old->permissionsFor($alex) === ['owner', 'power', 'console', 'password']);
check('sub-user has only theirs', $old->permissionsFor($sam) === ['power']);
check('stranger has none', $old->permissionsFor($lou) === []);
check('accessible: owner and sub-user', Vm::query()->accessibleBy($sam)->count() === 1 && Vm::query()->accessibleBy($lou)->count() === 0);

// ---- hosts ----
$proxmox = app(ProxmoxService::class);
refused('address must be https', fn () => $proxmox->saveHost(['name' => 'x', 'url' => 'http://pve2.monsite.fr', 'token_id' => 'root@pam!a', 'token_secret' => 's']), 'url');
refused('secret needed for a new host', fn () => $proxmox->saveHost(['name' => 'x', 'url' => 'pve2.monsite.fr', 'token_id' => 'root@pam!a', 'token_secret' => '']), 'secret_required');
$host2 = $proxmox->saveHost(['name' => ' PVE 2 ', 'url' => 'PVE2.monsite.fr', 'token_id' => 'root@pam!b', 'token_secret' => 'second']);
check('address completed with the port', $host2->url === 'https://pve2.monsite.fr:8006' && $host2->name === 'PVE 2');
check('secret encrypted', $host2->token_secret !== 'second' && Crypt::decryptString($host2->token_secret) === 'second');
$proxmox->saveHost(['name' => 'PVE 2', 'url' => 'pve2.monsite.fr:8007', 'token_id' => 'root@pam!b', 'token_secret' => ''], $host2);
check('empty secret keeps the old one', Crypt::decryptString($host2->refresh()->token_secret) === 'second' && $host2->url === 'https://pve2.monsite.fr:8007');
check('hidden from JSON', ! array_key_exists('token_secret', $host2->toArray()));

$host = Host::query()->findOrFail(1);
$base = 'https://pve.monsite.fr:8006/api2/json';
Http::fake([$base.'/version' => Http::response(['data' => ['version' => '8.3.2']])]);
check('version asked with the token', $proxmox->client($host)->version() === '8.3.2' && collect(Http::recorded())->contains(fn ($pair) => $pair[0]->hasHeader('Authorization', 'PVEAPIToken=root@pam!panel=pve-secret')));
Http::swap(new Illuminate\Http\Client\Factory());
Http::fake([$base.'/*' => Http::response(['data' => null], 401)]);
refused('refused token said', fn () => $proxmox->client($host)->version(), 'token_refused');
Http::swap(new Illuminate\Http\Client\Factory());
Http::fake([$base.'/*' => Http::response(['data' => null], 403)]);
refused('missing permission said', fn () => $proxmox->client($host)->version(), 'token_permission');

// ---- creating a VPS ----
Ip::query()->create(['host_id' => 1, 'address' => '203.0.113.50', 'cidr' => 32, 'gateway' => '203.0.113.1', 'mac' => '02:00:00:aa:bb:cc']);
$ip = Ip::query()->firstOrFail();
$state = ['tasks' => [], 'config' => []];
Http::swap(new Illuminate\Http\Client\Factory());
Http::fake(function ($request) use ($base, &$state) {
    $url = $request->url();
    $path = substr(strtok($url, '?'), strlen($base));
    $method = $request->method();
    if ($path === '/cluster/resources') {
        return Http::response(['data' => [
            ['type' => 'qemu', 'vmid' => 9000, 'node' => 'pve1', 'name' => 'debian-12', 'template' => 1, 'maxdisk' => 10 * 1024 ** 3],
            ['type' => 'qemu', 'vmid' => 100, 'node' => 'pve1', 'name' => 'old', 'status' => 'running', 'cpu' => 0.25, 'maxcpu' => 2, 'mem' => 1024, 'maxmem' => 2048],
        ]]);
    }
    if ($path === '/cluster/nextid') { return Http::response(['data' => '100']); }
    if (preg_match('#/qemu/9000/clone$#', $path)) { $state['clone'] = $request->data(); return Http::response(['data' => 'UPID:pve1:clone']); }
    if (preg_match('#/tasks/([^/]+)/status$#', $path, $m)) {
        $upid = rawurldecode($m[1]);
        $state['tasks'][$upid] = ($state['tasks'][$upid] ?? 0) + 1;
        return Http::response(['data' => $state['tasks'][$upid] < 2 ? ['status' => 'running'] : ['status' => 'stopped', 'exitstatus' => $upid === 'UPID:pve1:fail' ? 'disk full' : 'OK']]);
    }
    if (preg_match('#/qemu/(\d+)/config$#', $path) && $method === 'GET') { return Http::response(['data' => ['net0' => 'virtio=AA:AA:AA:AA:AA:AA,bridge=vmbr0', 'boot' => 'order=scsi0;net0', 'scsi0' => 'local:vm-101-disk-0,size=10G', 'ide2' => 'local:cloudinit,media=cdrom']]); }
    if (preg_match('#/qemu/(\d+)/config$#', $path) && $method === 'POST') { $state['config'] = $request->data(); return Http::response(['data' => null]); }
    if (preg_match('#/qemu/(\d+)/resize$#', $path)) { $state['resize'] = $request->data(); return Http::response(['data' => null]); }
    if (preg_match('#/qemu/(\d+)/status/start$#', $path)) { return Http::response(['data' => 'UPID:pve1:start']); }
    if (preg_match('#/qemu/(\d+)/status/current$#', $path)) { return Http::response(['data' => ['status' => $state['running'] ?? 'stopped']]); }
    if (preg_match('#/qemu/(\d+)/status/stop$#', $path)) { $state['running'] = 'stopped'; return Http::response(['data' => 'UPID:pve1:stop']); }
    if (preg_match('#/qemu/(\d+)$#', $path) && $method === 'DELETE') { $state['destroyed'] = $url; return Http::response(['data' => 'UPID:pve1:destroy']); }
    return Http::response(['data' => null], 404);
});
Queue::fake();
$provisioner = app(ProxmoxProvisioner::class);
refused('unknown template', fn () => $provisioner->create($host, $sam, ['template' => 1234, 'name' => 'x', 'cores' => 1, 'memory' => 512, 'disk' => 20]), 'template');
refused('bad SSH key', fn () => $provisioner->create($host, $sam, ['template' => 9000, 'name' => 'x', 'cores' => 1, 'memory' => 512, 'disk' => 20, 'ssh_key' => 'hello']), 'ssh_key');
refused('disk smaller than the template', fn () => $provisioner->create($host, $sam, ['template' => 9000, 'name' => 'x', 'cores' => 1, 'memory' => 512, 'disk' => 5]), 'disk_small');
$vm = $provisioner->create($host, $sam, ['template' => 9000, 'name' => 'Mon Serveur Été', 'cores' => 2, 'memory' => 2048, 'disk' => 20, 'ip' => $ip->id, 'ssh_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIExample sam@pc']);
check('VPS shows at once, being created', $vm->state === 'clone' && $vm->user_id === 2 && $vm->node === 'pve1');
check('id past the ones the panel holds', $vm->vmid === 101);
check('hostname made from the name', $vm->spec['hostname'] === 'mon-serveur-ete');
check('password kept encrypted', strlen(Crypt::decryptString((string) $vm->password)) === 16);
check('address reserved', $ip->refresh()->vm_id === $vm->id);
check('creation job queued', Queue::pushed(VmJob::class, fn (VmJob $job) => $job->vmId === $vm->id)->count() === 1);
refused('address no longer free', fn () => $provisioner->create($host, $lou, ['template' => 9000, 'name' => 'y', 'cores' => 1, 'memory' => 512, 'disk' => 20, 'ip' => $ip->id]), 'ip_taken');

$steps = 0;
$vm = $vm->fresh(['host', 'ip']);
while ($provisioner->step($vm) && $steps < 30) { $steps++; $vm = $vm->fresh(['host', 'ip']); }
$vm = $vm->fresh();
check('creation reaches ready', $vm->state === 'ready' && $vm->task === null && $vm->attempts === 0);
check('cloned from the template', ($state['clone']['newid'] ?? null) == 101 && ($state['clone']['full'] ?? null) == 1);
check('configured: cores, memory, address, MAC, key', $state['config']['cores'] == 2 && $state['config']['memory'] == 2048
    && $state['config']['ipconfig0'] === 'ip=203.0.113.50/32,gw=203.0.113.1'
    && $state['config']['net0'] === 'virtio=02:00:00:AA:BB:CC,bridge=vmbr0'
    && rawurldecode($state['config']['sshkeys']) === 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIExample sam@pc'
    && $state['config']['cipassword'] === Crypt::decryptString((string) $vm->password));
check('boot disk grown', ($state['resize']['disk'] ?? '') === 'scsi0' && ($state['resize']['size'] ?? '') === '20G');

// ---- a step that keeps failing ----
$failing = Vm::query()->create(['uuid' => (string) Illuminate\Support\Str::uuid(), 'host_id' => 1, 'node' => 'pve1', 'vmid' => 150, 'user_id' => 3, 'name' => 'Fail', 'state' => 'clone', 'task' => 'UPID:pve1:fail', 'spec' => ['template' => 9000, 'hostname' => 'fail']]);
$state['tasks']['UPID:pve1:fail'] = 5;
$provisioner->step($failing->fresh(['host', 'ip']));
$failing = $failing->fresh();
check('a failed Proxmox task stops the creation', $failing->state === 'failed' && str_contains((string) $failing->error, 'disk full') && $failing->spec['failed_step'] === 'clone');
$provisioner->retry($failing);
check('retry starts again from the failed step', $failing->fresh()->state === 'clone' && $failing->fresh()->error === null);

// ---- what the person sees ----
$present = $proxmox->present($vm, ['status' => 'running', 'qmpstatus' => 'running', 'cpu' => 0.5, 'maxcpu' => 2, 'mem' => 1024, 'maxmem' => 2048, 'uptime' => 60]);
check('present: figures, never the numbers of Proxmox', $present['status'] === 'running' && $present['cpu'] == 50.0 && ! array_key_exists('vmid', $present) && ! array_key_exists('node', $present));
check('present: being created', $proxmox->present($failing->fresh(), null)['state'] === 'creating');
check('busy while locked', $proxmox->status(['status' => 'running', 'lock' => 'backup']) === 'busy');
$live = $proxmox->live(Vm::query()->whereKey([7])->with('host')->get());
check('live figures asked per host', ($live[7]['cpu'] ?? null) == 0.25);

// ---- deleting a VPS ----
$state['running'] = 'running';
$provisioner->delete($vm);
check('deletion job queued', Queue::pushed(VmJob::class, fn (VmJob $job) => $job->vmId === $vm->id)->count() === 2);
$steps = 0;
$vm = $vm->fresh(['host', 'ip']);
while ($vm && $provisioner->step($vm) && $steps < 30) { $steps++; $vm = Vm::query()->with(['host', 'ip'])->find($vm->id); }
check('machine stopped and destroyed with its disks', str_contains((string) ($state['destroyed'] ?? ''), 'purge=1') && str_contains((string) $state['destroyed'], 'destroy-unreferenced-disks=1'));
check('VPS gone from the panel, address free again', Vm::query()->where('vmid', 101)->doesntExist() && $ip->refresh()->vm_id === null);

// ---- the console ----
check('console off without the relay', $proxmox->consoleAvailable() === false || is_file(storage_path('app/vnc/.alive')));

// ---- Mini VPS ----
DB::table('eggs')->insert([['id' => 1, 'name' => 'Paper', 'features' => json_encode(['eula'])], ['id' => 2, 'name' => 'Mini VPS (Linux)', 'features' => json_encode(['mini_vps'])]]);
DB::table('servers')->insert([
    ['id' => 1, 'uuid' => 'u1', 'uuidShort' => 'aaaa1111', 'name' => 'Linux', 'owner_id' => 1, 'egg_id' => 2],
    ['id' => 2, 'uuid' => 'u2', 'uuidShort' => 'bbbb2222', 'name' => 'Paper', 'owner_id' => 1, 'egg_id' => 1],
    ['id' => 3, 'uuid' => 'u3', 'uuidShort' => 'cccc3333', 'name' => 'Lou Linux', 'owner_id' => 3, 'egg_id' => 2],
]);
DB::table('subusers')->insert(['user_id' => 2, 'server_id' => 3]);
$mini = app(MiniVps::class);
check('Mini VPS of the owner only', array_column($mini->of($alex), 'identifier') === ['aaaa1111']);
check('Mini VPS shared with a sub-user', array_column($mini->of($sam), 'identifier') === ['cccc3333']);
check('Mini VPS egg found by its feature', $mini->eggs()->pluck('id')->all() === [2]);

echo "{$passes} passed, {$fails} failed\n";
exit($fails > 0 ? 1 : 0);
