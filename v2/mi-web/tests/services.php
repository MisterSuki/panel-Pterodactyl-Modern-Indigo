<?php
// Exercises the web services against a Pterodactyl 2.0 checkout, on an in-memory SQLite database (never a real one):
//   php tests/services.php /path/to/panel
// Nothing reaches a DNS provider, a resolver, a site or Wings: those are replaced by fakes.
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:'); putenv('CACHE_STORE=array'); putenv('QUEUE_CONNECTION=sync'); putenv('SESSION_DRIVER=array'); putenv('MAIL_MAILER=array');
$_ENV['DB_CONNECTION'] = 'sqlite'; $_ENV['DB_DATABASE'] = ':memory:'; $_ENV['CACHE_STORE'] = 'array'; $_ENV['QUEUE_CONNECTION'] = 'sync'; $_ENV['MAIL_MAILER'] = 'array';
$panel = $argv[1];
require $panel.'/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'ModernIndigo\\Web\\')) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('ModernIndigo\\Web\\'))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$app = require $panel.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false, 'app.url' => 'https://panel.monsite.fr', 'mail.default' => 'array']);
app('translator')->addNamespace('ext-mi-web', __DIR__.'/../resources/lang');

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use ModernIndigo\Web\Models\{CustomDomain, MailBox, MailDomain, Subdomain, WebDomain, WebsiteMonitor, Zone};
use ModernIndigo\Web\Services\{CustomDomainService, MailHosting, Resolver, SubdomainService, WebHostingService, WebInstaller, WebSettings, WebsiteMonitorService, WebsiteService};
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Data\ServerState;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\{Allocation, Node, Server};

$fails = 0; $passes = 0;
function check(string $label, bool $ok): void { global $fails, $passes; if ($ok) { $passes++; } else { $fails++; echo "FAIL $label\n"; } }
function refused(string $label, callable $call, string $key): void {
    try { $call(); check($label, false); } catch (DisplayException $e) { check($label, $e->getMessage() === trans('ext-mi-web::messages.errors.'.$key, ['max' => 1]) || str_contains($e->getMessage(), (string) strtok(trans('ext-mi-web::messages.errors.'.$key), ':'))); }
}

// The DNS as the tests want it.
class FakeResolver extends Resolver
{
    /** @var array<string, list<string>> */
    public array $addresses = [];
    /** @var array<string, list<string>|null> */
    public array $records = [];
    public function addressesOf(string $hostname): array { return $this->addresses[mb_strtolower($hostname)] ?? []; }
    public function lookup(string $name, string $type): ?array { return array_key_exists($type.' '.$name, $this->records) ? $this->records[$type.' '.$name] : []; }
}
$dns = new FakeResolver();
app()->instance(Resolver::class, $dns);

// ---- the tables of the panel, as a 1.x panel with subdomains would have them ----
Schema::create('users', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('username'); $t->string('email'); $t->boolean('root_admin')->default(false); $t->string('password')->default(''); $t->string('language')->default('en'); $t->timestamps(); });
Schema::create('nodes', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('name'); $t->string('fqdn'); $t->string('daemon_token_id')->nullable(); $t->text('daemon_token')->nullable(); $t->timestamps(); });
Schema::create('eggs', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('author')->default('x'); $t->string('name'); $t->json('features')->nullable(); $t->json('docker_images')->nullable(); $t->unsignedInteger('config_from')->nullable(); $t->text('startup')->nullable(); $t->timestamps(); });
Schema::create('egg_variables', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('egg_id'); $t->string('name')->default(''); $t->string('env_variable'); $t->text('default_value')->nullable(); $t->timestamps(); });
Schema::create('server_variables', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('server_id'); $t->unsignedInteger('variable_id'); $t->text('variable_value')->nullable(); $t->timestamps(); });
Schema::create('servers', function (Blueprint $t) { $t->increments('id'); $t->string('uuid'); $t->string('uuidShort'); $t->unsignedInteger('node_id')->default(1); $t->string('name'); $t->unsignedInteger('owner_id'); $t->unsignedInteger('egg_id')->default(1); $t->unsignedInteger('allocation_id')->nullable(); $t->string('status')->nullable(); $t->string('image')->default(''); $t->integer('memory')->default(1024); $t->integer('disk')->default(1024); $t->integer('database_limit')->default(1); $t->integer('subdomain_limit')->nullable(); $t->timestamps(); });
Schema::create('allocations', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('node_id')->default(1); $t->string('ip')->default('203.0.113.42'); $t->text('ip_alias')->nullable(); $t->integer('port')->default(25565); $t->unsignedInteger('server_id')->nullable(); $t->timestamps(); });
Schema::create('settings', function (Blueprint $t) { $t->increments('id'); $t->string('key')->unique(); $t->text('value'); });
Schema::create('extension_settings', function (Blueprint $t) { $t->increments('id'); $t->string('extension'); $t->string('key'); $t->string('scope')->default('global'); foreach (['user', 'server', 'node', 'egg', 'location', 'mount', 'database_host'] as $s) { $t->unsignedInteger($s.'_id')->nullable(); } $t->boolean('is_secret')->default(false); $t->text('value')->nullable(); $t->timestamps(); $t->unique(['extension', 'scope', 'key']); });
// A 1.x zone and subdomain that have to stay.
Schema::create('subdomain_domains', function (Blueprint $t) { $t->increments('id'); $t->string('domain', 191)->unique(); $t->string('provider', 32); $t->text('credentials'); $t->string('zone_id', 191)->nullable(); $t->boolean('available')->default(true); $t->timestamps(); });

DB::table('users')->insert([
    ['id' => 1, 'username' => 'alex', 'email' => 'alex@monsite.fr', 'language' => 'fr'],
    ['id' => 2, 'username' => 'sam', 'email' => 'sam@monsite.fr', 'language' => 'en'],
]);
DB::table('nodes')->insert([['id' => 1, 'name' => 'Node 1', 'fqdn' => 'node1.monsite.fr'], ['id' => 2, 'name' => 'Node 2', 'fqdn' => 'node2.monsite.fr']]);
DB::table('eggs')->insert([
    ['id' => 1, 'name' => 'Paper', 'features' => json_encode(['eula']), 'docker_images' => json_encode(['Java 21' => 'ghcr.io/java:21'])],
    ['id' => 2, 'name' => 'Site PHP', 'features' => json_encode(['web']), 'docker_images' => json_encode(['PHP 8.3' => 'modern-indigo/web:php8.3', 'PHP 8.4' => 'modern-indigo/web:php8.4'])],
    ['id' => 3, 'name' => 'Site Node.js', 'features' => json_encode(['web']), 'docker_images' => json_encode(['Node 22' => 'modern-indigo/node:22'])],
]);
DB::table('settings')->insert([
    ['key' => 'subdomains:default_limit', 'value' => '2'],
    ['key' => 'subdomains:user_domains', 'value' => '1'],
    ['key' => 'web:acme_email', 'value' => 'ssl@monsite.fr'],
    ['key' => 'mail:hostname', 'value' => 'mail.monsite.fr'],
    ['key' => 'mail:max_boxes', 'value' => '2'],
]);
DB::table('subdomain_domains')->insert(['id' => 5, 'domain' => 'jeu.fr', 'provider' => 'cloudflare', 'credentials' => Illuminate\Support\Facades\Crypt::encryptString(json_encode(['token' => 'cf-token'])), 'zone_id' => 'zone-5', 'available' => true]);
DB::table('servers')->insert([
    ['id' => 10, 'uuid' => 'uuid-10', 'uuidShort' => 'aaaa1111', 'name' => 'Survie', 'owner_id' => 1, 'egg_id' => 1, 'allocation_id' => 1, 'node_id' => 1, 'image' => 'ghcr.io/java:21', 'subdomain_limit' => 3],
    ['id' => 20, 'uuid' => 'uuid-20', 'uuidShort' => 'bbbb2222', 'name' => 'Mon site', 'owner_id' => 1, 'egg_id' => 2, 'allocation_id' => 2, 'node_id' => 1, 'image' => 'modern-indigo/web:php8.3', 'subdomain_limit' => null],
    ['id' => 30, 'uuid' => 'uuid-30', 'uuidShort' => 'cccc3333', 'name' => 'Sam', 'owner_id' => 2, 'egg_id' => 1, 'allocation_id' => 3, 'node_id' => 2, 'image' => 'ghcr.io/java:21', 'subdomain_limit' => null],
]);
DB::table('allocations')->insert([
    ['id' => 1, 'node_id' => 1, 'ip' => '203.0.113.42', 'port' => 25565, 'server_id' => 10],
    ['id' => 2, 'node_id' => 1, 'ip' => '203.0.113.42', 'port' => 8080, 'server_id' => 20],
    ['id' => 3, 'node_id' => 2, 'ip' => '10.0.0.5', 'port' => 25565, 'server_id' => 30],
    ['id' => 4, 'node_id' => 1, 'ip' => '203.0.113.42', 'port' => 8081, 'server_id' => null],
]);

// ---- the migrations of the extension ----
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) { (require $file)->up(); }
check('tables made', Schema::hasTable('server_web_domains') && Schema::hasTable('server_mail_boxes') && Schema::hasTable('mi_web_server_limits'));
check('1.x zone kept', Zone::query()->find(5)?->secrets()['token'] === 'cf-token');
$subdomains = app(SubdomainService::class);
$survie = Server::query()->findOrFail(10); $site = Server::query()->findOrFail(20); $sam = Server::query()->findOrFail(30);
check('1.x server limit imported', $subdomains->limitFor($survie) === 3);
check('1.x default limit imported', $subdomains->limitFor($site) === 2);
$custom = app(CustomDomainService::class);
check('1.x settings imported', $custom->enabled() && app(WebHostingService::class)->acmeEmail() === 'ssl@monsite.fr' && app(MailHosting::class)->hostname() === 'mail.monsite.fr');
(require glob(__DIR__.'/../database/migrations/*import_settings.php')[0])->up();
check('import runs twice safely', $subdomains->limitFor($site) === 2);

// ---- subdomains ----
Http::fake([
    'api.cloudflare.com/client/v4/zones/zone-5/dns_records/*' => Http::response(['success' => true, 'result' => ['id' => 'gone']]),
    'api.cloudflare.com/client/v4/zones/zone-5/dns_records' => Http::sequence()->push(['success' => true, 'result' => ['id' => 'rec-1']])->push(['success' => true, 'result' => ['id' => 'rec-2']])->push(['success' => true, 'result' => ['id' => 'rec-3']])->push(['success' => true, 'result' => ['id' => 'rec-4']]),
    '*' => Http::response(['success' => true, 'result' => []]),
]);
$zone = Zone::query()->findOrFail(5);
$survie->load('allocation');
$play = $subdomains->create($survie, $zone, 'play', $survie->allocation, 'notes');
check('subdomain made', $play->fqdn() === 'play.jeu.fr' && count($play->records) >= 1 && $play->records[0]['type'] === 'A' && $play->records[0]['content'] === '203.0.113.42');
check('record sent to Cloudflare', collect(Http::recorded())->contains(fn ($pair) => $pair[0]->method() === 'POST' && ($pair[0]->data()['name'] ?? '') === 'play.jeu.fr' && $pair[0]->hasHeader('Authorization', 'Bearer cf-token')));
refused('name taken', fn () => $subdomains->create($survie, $zone, 'play', $survie->allocation, null), 'subdomain_taken');
refused('name reserved', fn () => $subdomains->create($survie, $zone, 'admin', $survie->allocation, null), 'subdomain_blocked');
refused('name invalid', fn () => $subdomains->create($survie, $zone, '-bad', $survie->allocation, null), 'subdomain_name');
$sam->load('allocation');
check('private address: the name of the node instead', $subdomains->address($sam->allocation->load('node')) === ['CNAME', 'node2.monsite.fr']);
DB::table('nodes')->where('id', 2)->update(['fqdn' => '10.0.0.6']);
refused('no public address refused', fn () => $subdomains->create($sam, $zone, 'sam', $sam->allocation->fresh(['node']), null), 'no_public_address');
$subdomains->setLimit($survie, 1);
refused('limit reached', fn () => $subdomains->create($survie, $zone, 'two', $survie->allocation, null), 'subdomain_limit');
$subdomains->setLimit($survie, null);
check('limit back to default', $subdomains->limitFor($survie) === 2);
Http::swap(new Illuminate\Http\Client\Factory()); Http::fake(['api.cloudflare.com/*' => Http::response(['success' => false, 'errors' => [['message' => 'boom']]], 500)]);
try { $subdomains->delete($play->refresh()->load('domain')); check('provider error stops a normal delete', false); } catch (DisplayException) { check('provider error stops a normal delete', Subdomain::query()->count() === 1); }
$subdomains->delete($play->refresh()->load('domain'), true);
check('forced delete removes it from the panel', Subdomain::query()->count() === 0);

// ---- own domains ----
Http::swap(new Illuminate\Http\Client\Factory()); Http::fake(['*' => Http::response(['success' => true, 'result' => ['id' => 'x']])]);
refused('panel domain refused', fn () => $custom->checkHostname('panel.monsite.fr'), 'hostname_panel');
refused('zone domain refused', fn () => $custom->checkHostname('play.jeu.fr'), 'hostname_zone');
refused('bad domain refused', fn () => $custom->checkHostname('not a domain'), 'hostname');
$dns->addresses['play.alex.fr'] = ['198.51.100.1'];
$own = $custom->create($survie, 'Play.Alex.fr.', $survie->allocation, null);
check('own domain cleaned and not verified yet', $own->hostname === 'play.alex.fr' && $own->verified_at === null);
check('records to create', $custom->records($own->load('allocation'))[0] === ['type' => 'A', 'name' => 'play.alex.fr', 'content' => '203.0.113.42']);
$dns->addresses['play.alex.fr'] = ['203.0.113.42'];
check('verified once the DNS leads to the server', $custom->verify($own) && $own->refresh()->verified_at !== null);
refused('own domain taken', fn () => $custom->checkHostname('play.alex.fr'), 'hostname_taken');

// ---- websites ----
$web = app(WebHostingService::class);
$site->load('egg', 'allocation');
check('a site is a website', WebHostingService::isWebsite($site) && ! WebHostingService::isWebsite($survie->load('egg')));
check('preview address while no domain', $web->previewUrl($site) === 'http://203.0.113.42:8080');
refused('node domain refused', fn () => $web->addOwnDomain($site, 'node1.monsite.fr'), 'hostname_node');
$dns->addresses['boutique-alex.fr'] = [];
$domain = $web->addOwnDomain($site, 'boutique-alex.fr');
check('domain waits for DNS', ! $domain->ready() && $web->primaryUrl($site) === null);
check('dns problem said', str_contains($web->dnsProblem($domain), 'boutique-alex.fr') && str_contains($web->dnsProblem($domain), '203.0.113.42'));
check('www record proposed', array_column($web->records($domain->load('custom.allocation')), 'name') === ['boutique-alex.fr', 'www.boutique-alex.fr']);
refused('one domain per site', fn () => $web->addOwnDomain($site, 'autre.fr'), 'site_one_domain');
$dns->addresses['boutique-alex.fr'] = ['203.0.113.42'];
$dns->addresses['www.boutique-alex.fr'] = ['203.0.113.42'];
check('domain checked', $web->check($domain->refresh()) && $domain->refresh()->ready() && $domain->www);
check('site address in HTTP until the certificate', $web->primaryUrl($site) === 'http://boutique-alex.fr' && $web->previewUrl($site) === null);
$node1 = Node::query()->findOrFail(1); $node2 = Node::query()->findOrFail(2);
$feed = $web->feed($node1);
check('agent feed', $feed['email'] === 'ssl@monsite.fr' && $feed['sites'][0]['hostname'] === 'boutique-alex.fr' && $feed['sites'][0]['aliases'] === ['www.boutique-alex.fr'] && $feed['hidden_ports'] === [8080]);
check('other node sees nothing', $web->feed($node2)['sites'] === []);
$web->saveReport($node2, [['hostname' => 'boutique-alex.fr', 'ssl' => 'active']], '2.0.0');
check('a node cannot touch another node\'s domain', $domain->refresh()->ssl_status === WebDomain::SSL_PENDING);
$web->saveReport($node1, [['hostname' => 'boutique-alex.fr', 'ssl' => 'active'], ['hostname' => 'boutique-alex.fr', 'ssl' => 'weird']], '2.0.0');
check('certificate reported', $domain->refresh()->ssl_status === WebDomain::SSL_ACTIVE && $web->primaryUrl($site) === 'https://boutique-alex.fr');
check('agent online', ($web->agentOf($node1)['online'] ?? false) === true && $web->agentOf($node2)['version'] === '2.0.0');

// ---- kinds of site ----
$sites = app(WebsiteService::class);
check('kinds: the web eggs only, PHP first', $sites->kinds()->pluck('id')->all() === [2, 3]);
$present = $sites->present($site);
check('versions listed', $present['kinds'][0]['versions'][1] === ['label' => 'PHP 8.4', 'image' => 'modern-indigo/web:php8.4']);
refused('unknown version refused', fn () => $sites->switchKind($site, 2, 'evil/image:1'), 'unknown_version');
refused('unknown kind refused', fn () => $sites->switchKind($site, 1, null), 'unknown_kind');
refused('not a website refused', fn () => $sites->switchKind($survie, 2, null), 'not_website');
check('PHP site detected', WebInstaller::isPhp($site) && ! WebInstaller::isPhp($survie));

// ---- the CMS installer refuses a stopped site ----
app()->instance(ReadsServerState::class, new class implements ReadsServerState { public function read(Server $server): ServerState { return new ServerState('offline', false, 0, 0, 0, 0); } });
refused('installer wants a running site', fn () => app(WebInstaller::class)->start($site, ['app' => 'wordpress', 'locale' => 'fr_FR']), 'install_start_site');

// ---- monitoring ----
app()->instance(ReadsServerState::class, new class implements ReadsServerState { public function read(Server $server): ServerState { return new ServerState('running', false, 0, 0, 0, 0); } });
$monitor = app(WebsiteMonitorService::class);
$model = WebsiteMonitor::query()->firstOrNew(['server_id' => 20]);
$down = Http::response('', 503);
Http::swap(new Illuminate\Http\Client\Factory()); Http::fake(['https://boutique-alex.fr' => Http::sequence()->push('', 503)->push('', 503)->push('ok', 200)]);
$mailer = app('mailer');
for ($i = 0; $i < 3; $i++) {
    $response = Http::get('https://boutique-alex.fr');
    $model = WebsiteMonitor::query()->firstOrNew(['server_id' => 20]);
    $model->ssl_checked_at = now();
    $monitor->record($site, $model, 'https://boutique-alex.fr', $response);
    if ($i === 0) { check('one failure: no alert yet', $model->state === 'down' && ! $model->alerted); }
    if ($i === 1) { check('two failures: alert', $model->alerted && $model->down_since !== null); }
}
check('back up', $model->state === 'up' && ! $model->alerted && $model->failures === 0);
$sent = $mailer->getSymfonyTransport()->messages();
check('owner warned twice, in their language', count($sent) === 2 && str_contains($sent[0]->getOriginalMessage()->getSubject(), 'ne répond plus') && str_contains($sent[1]->getOriginalMessage()->getSubject(), 'répond de nouveau'));
$shown = $monitor->present($site);
check('uptime', abs((float) $shown['uptime_24h'] - 33.33) < 0.01 && $shown['state'] === 'up');

// ---- mail ----
$mail = app(MailHosting::class);
$mailSite = $mail->enable($site);
check('mail on for the own domain of the site', $mailSite->hostname === 'boutique-alex.fr');
refused('mail needs an own domain', fn () => $mail->enable($survie), 'mail_domain_first');
$box = $mail->addBox($site, 'Contact', 'motdepasse1');
check('mailbox made', $box->address === 'contact@boutique-alex.fr' && str_starts_with($box->password, '{SHA512-CRYPT}$6$') && crypt('motdepasse1', substr($box->password, 14)) === substr($box->password, 14));
refused('bad local part', fn () => $mail->addBox($site, 'a..b', 'motdepasse1'), 'mail_local');
refused('short password', fn () => $mail->addBox($site, 'info', 'court'), 'mail_password');
refused('address exists', fn () => $mail->addBox($site, 'contact', 'motdepasse1'), 'mail_exists');
$mail->addBox($site, 'info', 'motdepasse2');
refused('mailbox limit', fn () => $mail->addBox($site, 'third', 'motdepasse3'), 'mail_limit');
$dns->records = ['MX boutique-alex.fr' => ['10 mail.monsite.fr.'], 'TXT boutique-alex.fr' => ['v=spf1 mx ~all'], 'TXT _dmarc.boutique-alex.fr' => null];
$states = array_column($mail->records($mailSite, true), 'status');
check('mail records checked', $states === ['ok', 'ok', 'pending', 'unknown']);
$token = $mail->newToken();
check('agent key', str_starts_with($token, 'pml_') && $mail->checkToken($token) && ! $mail->checkToken('pml_wrong') && ! $mail->checkToken(null));
check('key kept as a hash only', DB::table('extension_settings')->where('value', $token)->doesntExist());
$mail->saveReport(['version' => '1.0', 'running' => true, 'dkim' => ['boutique-alex.fr' => 'v=DKIM1; k=rsa; p=ABC'], 'usage' => ['contact@boutique-alex.fr' => 2048], 'errors' => []]);
check('DKIM and usage saved', $mailSite->refresh()->dkim === 'v=DKIM1; k=rsa; p=ABC' && $box->refresh()->used_bytes === 2048 && $mail->agent()['online'] === true);
$feedMail = $mail->feed();
check('mail feed', $feedMail['domains'] === ['boutique-alex.fr'] && count($feedMail['boxes']) === 2 && $feedMail['hostname'] === 'mail.monsite.fr');
DB::table('servers')->where('id', 20)->update(['status' => 'suspended']);
check('suspended site served no more', app(MailHosting::class)->feed()['domains'] === []);
DB::table('servers')->where('id', 20)->update(['status' => null]);

// ---- removing the domain of the site ----
$web->remove($domain->refresh());
check('the parent domain of the panel is refused', (function () use ($web, $survie) { try { app(CustomDomainService::class)->checkHostname('monsite.fr'); return false; } catch (DisplayException) { return true; } })());
check('domain removed with its own domain', WebDomain::query()->count() === 0 && CustomDomain::query()->where('hostname', 'boutique-alex.fr')->doesntExist());
check('mail no longer served once the domain left', app(MailHosting::class)->feed()['domains'] === []);
$mail->disable($site);
check('mail off removes the boxes', MailBox::query()->count() === 0 && MailDomain::query()->count() === 0);

echo "{$passes} passed, {$fails} failed\n";
exit($fails > 0 ? 1 : 0);
