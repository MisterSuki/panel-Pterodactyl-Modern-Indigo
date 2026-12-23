<?php
// Exercises the AI assistant and the Claude connector against a Pterodactyl 2.0 checkout, on an in-memory SQLite
// database (never a real one):
//   php tests/services.php /path/to/panel
// Nothing reaches Groq or Wings: they are replaced by fakes.
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:'); putenv('CACHE_STORE=array'); putenv('QUEUE_CONNECTION=sync'); putenv('SESSION_DRIVER=array');
$_ENV['DB_CONNECTION'] = 'sqlite'; $_ENV['DB_DATABASE'] = ':memory:'; $_ENV['CACHE_STORE'] = 'array'; $_ENV['QUEUE_CONNECTION'] = 'sync';
$panel = $argv[1];
require $panel.'/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'ModernIndigo\\Assistant\\')) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('ModernIndigo\\Assistant\\'))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$app = require $panel.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false, 'app.url' => 'https://panel.monsite.fr/']);
app('translator')->addNamespace('ext-mi-assistant', __DIR__.'/../resources/lang');

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use ModernIndigo\Assistant\Http\Controllers\ClaudeController;
use ModernIndigo\Assistant\Http\Controllers\McpController;
use ModernIndigo\Assistant\Models\{ClaudeConnection, FileChange};
use ModernIndigo\Assistant\Services\{AssistantFiles, AssistantSettings, ChangedSinceException, PanelMcp, SecretMask, ServerAssistant, ToolError};
use Pterodactyl\Contracts\Files\{DeletesFiles, ListsDirectories, ReadsFileContents, WritesFileContents};
use Pterodactyl\Contracts\Servers\{ReadsServerLogs, ReadsServerState, SendsServerCommands, SendsServerPower};
use Pterodactyl\Data\ServerState;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\{Server, User};

$fails = 0; $passes = 0;
function check(string $label, bool $ok): void { global $fails, $passes; if ($ok) { $passes++; } else { $fails++; echo "FAIL $label\n"; } }
function refused(string $label, callable $call, string $key): void {
    try { $call(); check($label, false); } catch (DisplayException $e) { check($label, $e->getMessage() === trans('ext-mi-assistant::messages.errors.'.$key, ['model' => 'bad/model', 'max' => 10])); }
}

// ---- a 1.x panel: two users, a server, a sub-user, the old settings of the assistant ----
Schema::create('users', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('username'); $t->string('email'); $t->boolean('root_admin')->default(false); $t->string('password')->default(''); $t->string('language')->default('en'); $t->timestamps(); });
Schema::create('eggs', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('author')->default('x'); $t->string('name'); $t->text('description')->nullable(); $t->json('features')->nullable(); $t->unsignedInteger('config_from')->nullable(); $t->timestamps(); });
Schema::create('egg_variables', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('egg_id'); $t->string('name'); $t->text('description')->nullable(); $t->string('env_variable'); $t->text('default_value')->nullable(); $t->boolean('user_viewable')->default(true); $t->boolean('user_editable')->default(true); $t->text('rules')->nullable(); $t->timestamps(); });
Schema::create('server_variables', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('server_id'); $t->unsignedInteger('variable_id'); $t->text('variable_value')->nullable(); $t->timestamps(); });
Schema::create('servers', function (Blueprint $t) { $t->increments('id'); $t->string('uuid'); $t->string('uuidShort'); $t->string('name'); $t->text('description')->nullable(); $t->unsignedInteger('owner_id'); $t->unsignedInteger('egg_id'); $t->unsignedInteger('allocation_id')->nullable(); $t->unsignedInteger('node_id')->default(1); $t->string('status')->nullable(); $t->string('image')->default('ghcr.io/pterodactyl/yolks:java_21'); $t->text('startup')->nullable(); $t->integer('memory')->default(2048); $t->integer('swap')->default(0); $t->integer('disk')->default(10240); $t->integer('cpu')->default(200); $t->integer('io')->default(500); $t->timestamps(); });
Schema::create('allocations', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('node_id')->default(1); $t->string('ip')->default('203.0.113.42'); $t->text('ip_alias')->nullable(); $t->integer('port')->default(25565); $t->unsignedInteger('server_id')->nullable(); $t->timestamps(); });
Schema::create('nodes', function (Blueprint $t) { $t->increments('id'); $t->string('name'); $t->timestamps(); });
Schema::create('subusers', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('user_id'); $t->unsignedInteger('server_id'); $t->json('permissions')->nullable(); $t->timestamps(); });
Schema::create('settings', function (Blueprint $t) { $t->increments('id'); $t->string('key')->unique(); $t->text('value'); });
Schema::create('extension_settings', function (Blueprint $t) { $t->increments('id'); $t->string('extension'); $t->string('key'); $t->string('scope')->default('global'); foreach (['user', 'server', 'node', 'egg', 'location', 'mount', 'database_host'] as $s) { $t->unsignedInteger($s.'_id')->nullable(); } $t->boolean('is_secret')->default(false); $t->text('value')->nullable(); $t->timestamps(); $t->unique(['extension', 'scope', 'key']); });
// The 1.x table of the changes, already there on a panel that used the assistant.
Schema::create('assistant_file_changes', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('server_id'); $t->unsignedInteger('user_id'); $t->string('path'); $t->string('summary')->default(''); $t->longText('before')->nullable(); $t->longText('after'); $t->longText('hunks'); $t->string('state', 16)->default('proposed'); $t->timestamp('applied_at')->nullable(); $t->timestamp('reverted_at')->nullable(); $t->timestamps(); });

DB::table('users')->insert([
    ['id' => 1, 'username' => 'alex', 'email' => 'alex@monsite.fr', 'root_admin' => false, 'language' => 'fr'],
    ['id' => 2, 'username' => 'sam', 'email' => 'sam@monsite.fr', 'root_admin' => false, 'language' => 'en'],
    ['id' => 3, 'username' => 'lou', 'email' => 'lou@monsite.fr', 'root_admin' => false, 'language' => 'en'],
]);
DB::table('nodes')->insert(['id' => 1, 'name' => 'Node 1']);
DB::table('eggs')->insert(['id' => 1, 'name' => 'Paper', 'description' => 'High performance Minecraft server.']);
DB::table('egg_variables')->insert([
    ['id' => 1, 'egg_id' => 1, 'name' => 'Server Jar File', 'env_variable' => 'SERVER_JARFILE', 'default_value' => 'server.jar', 'user_viewable' => true],
    ['id' => 2, 'egg_id' => 1, 'name' => 'RCON password', 'env_variable' => 'RCON_PASSWORD', 'default_value' => '', 'user_viewable' => true],
    ['id' => 3, 'egg_id' => 1, 'name' => 'Hidden build', 'env_variable' => 'BUILD', 'default_value' => 'secret-build', 'user_viewable' => false],
]);
DB::table('allocations')->insert(['id' => 1, 'server_id' => 1]);
DB::table('servers')->insert(['id' => 1, 'uuid' => 'aaaaaaaa-1111-4111-8111-111111111111', 'uuidShort' => 'aaaaaaaa', 'name' => 'Survie', 'owner_id' => 1, 'egg_id' => 1, 'allocation_id' => 1, 'startup' => 'java -Xmx{{SERVER_MEMORY}}M -jar {{SERVER_JARFILE}} --rcon {{RCON_PASSWORD}} {{BUILD}}']);
DB::table('server_variables')->insert([['server_id' => 1, 'variable_id' => 1, 'variable_value' => 'paper.jar'], ['server_id' => 1, 'variable_id' => 2, 'variable_value' => 'hunter2']]);
DB::table('subusers')->insert(['user_id' => 2, 'server_id' => 1, 'permissions' => json_encode(['websocket.connect', 'file.read', 'file.read-content'])]);
DB::table('settings')->insert([
    ['key' => 'assistant:enabled', 'value' => '1'],
    ['key' => 'assistant:key', 'value' => Crypt::encryptString('gsk_old_key_1234567890abcd')],
    ['key' => 'assistant:model', 'value' => 'llama-3.3-70b-versatile'],
    ['key' => 'assistant:audience', 'value' => 'all'],
    ['key' => 'assistant:daily', 'value' => '2'],
]);
DB::table('assistant_file_changes')->insert(['server_id' => 1, 'user_id' => 1, 'path' => '/old.txt', 'summary' => 'old', 'before' => 'a', 'after' => 'b', 'hunks' => '[]', 'state' => 'applied', 'created_at' => now(), 'updated_at' => now()]);

// ---- the migrations of the extension ----
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) { (require $file)->up(); }
check('tables made', Schema::hasTable('claude_connections') && Schema::hasTable('assistant_file_changes'));
check('1.x changes kept', FileChange::query()->where('path', '/old.txt')->exists());
$settings = app(AssistantSettings::class);
check('settings imported', $settings->enabled() && $settings->key() === 'gsk_old_key_1234567890abcd' && $settings->model() === 'llama-3.3-70b-versatile' && $settings->daily() === 2 && $settings->audience() === 'all');
check('key stored as a secret', DB::table('extension_settings')->where('key', 'groq_key')->value('is_secret') == 1 && DB::table('extension_settings')->where('key', 'groq_key')->value('value') !== 'gsk_old_key_1234567890abcd');
Extensions::settings('mi-assistant')->set('model', 'openai/gpt-oss-120b');
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) { (require $file)->up(); }
check('migrations run twice safely, settings kept', $settings->model() === 'openai/gpt-oss-120b' && FileChange::query()->count() === 1);

// ---- fakes of Wings ----
final class FakeWings implements ReadsFileContents, WritesFileContents, ListsDirectories, DeletesFiles, SendsServerCommands
{
    /** @var array<string, string> */
    public array $files = [];
    public array $commands = [];
    public array $signals = [];
    public array $logs = [];
    public function read(Server $server, string $path, ?int $maxBytes = null): string { return $this->files[$path] ?? throw new RuntimeException('404'); }
    public function write(Server $server, string $path, string $contents): void { $this->files[$path] = $contents; }
    public function list(Server $server, string $directory = '/'): array
    {
        $out = [];
        foreach (array_keys($this->files) as $path) {
            if (str_replace('\\', '/', dirname($path)) === (rtrim($directory, '/') ?: '/')) { $out[] = ['name' => basename($path), 'size' => strlen($this->files[$path]), 'file' => true]; }
        }
        return $out;
    }
    public function delete(Server $server, ?string $root, array $files): void { foreach ($files as $f) { unset($this->files[rtrim((string) $root, '/').'/'.$f]); } }
    public function send(Server $server, string $command): void { $this->commands[] = $command; }
}
$wings = new FakeWings();
$wings->files = ['/server.properties' => "motd=Hello\r\nmax-players=20\r\nrcon.password=hunter2\r\n", '/eula.txt' => 'eula=false'];
$wings->logs = ["\e[31m[12:00:01] [Server thread/ERROR]: Could not load plugin\e[0m", '[12:00:02] [Server thread/WARN]: Can\'t keep up!', '[12:00:03] [Server thread/WARN]: Can\'t keep up!', '[12:00:04] [Server thread/WARN]: Can\'t keep up!', 'token=abc123secret'];
foreach ([ReadsFileContents::class, WritesFileContents::class, ListsDirectories::class, DeletesFiles::class, SendsServerCommands::class] as $contract) { app()->instance($contract, $wings); }
app()->instance(ReadsServerLogs::class, new class($wings) implements ReadsServerLogs { public function __construct(private FakeWings $wings) {} public function read(Server $server, int $lines = self::MAX_LINES): array { return array_slice($this->wings->logs, -$lines); } });
app()->instance(SendsServerPower::class, new class($wings) implements SendsServerPower { public function __construct(private FakeWings $wings) {} public function send(Server $server, string $signal): void { $this->wings->signals[] = $signal; } });
app()->instance(ReadsServerState::class, new class implements ReadsServerState { public function read(Server $server): ServerState { return new ServerState('running', false, 512 * 1024 ** 2, 37.5, 1024 ** 3, 0, 0, 3_600_000); } });
// The activity log of the panel needs its tables: here, every call is accepted and forgotten.
Activity::swap(new class { public function __call(string $name, array $arguments): static { return $this; } });

$alex = User::query()->findOrFail(1); $sam = User::query()->findOrFail(2); $lou = User::query()->findOrFail(3);
$server = Server::query()->findOrFail(1);

// ---- secrets ----
$masked = SecretMask::hide("key gsk_abcdefghijklmnopqrstuvwx\npassword=hunter2\nhttps://discord.com/api/webhooks/1/abc\nset sv_licenseKey \"cfxk_abc\"");
check('secrets hidden', ! str_contains($masked, 'gsk_abcdef') && ! str_contains($masked, 'hunter2') && ! str_contains($masked, '/1/abc') && ! str_contains($masked, 'cfxk_abc') && substr_count($masked, '(hidden)') === 4);

// ---- console ----
$assistant = app(ServerAssistant::class);
$console = $assistant->console($server, 100);
check('console read from Wings, cleaned', str_contains($console, '[Server thread/ERROR]: Could not load plugin') && ! str_contains($console, "\e["));
check('repeated lines grouped', str_contains($console, "Can't keep up!   [x3]") && substr_count($console, 'keep up') === 1);
check('console secrets hidden', str_contains($console, 'token=(hidden)'));

// ---- context ----
$context = $assistant->context($server, $alex);
check('context: game, start, port', str_contains($context, 'Paper') && str_contains($context, 'java -Xmx2048M -jar paper.jar') && str_contains($context, 'Main port: 25565'));
check('context: secret variable hidden, also in the start command', ! str_contains($context, 'hunter2') && str_contains($context, '--rcon (hidden)') && str_contains($context, 'RCON password (RCON_PASSWORD) = (hidden)'));
check('context: variable not viewable left out', ! str_contains($context, 'secret-build') && ! str_contains($context, 'Hidden build'));
check('context: files and state', str_contains($context, 'server.properties') && str_contains($context, 'State: running'));
check('instructions in the language of the person', str_contains($assistant->instructions($alex), 'Always answer in French.'));
$samContext = $assistant->context($server, $sam);
check('no startup for a sub-user without the right', ! str_contains($samContext, 'Start command') && ! str_contains($samContext, 'paper.jar --rcon'));

// ---- files ----
$files = app(AssistantFiles::class);
try { $files->cleanPath('/plugins/../../etc/passwd'); check('.. refused', false); } catch (ToolError) { check('.. refused', true); }
check('path cleaned', $files->cleanPath('plugins//x/./y.yml') === '/plugins/x/y.yml');
$proposed = [];
check('read hides secrets', str_contains($files->run($server, $alex, 'read_file', ['path' => '/server.properties'], $proposed), 'rcon.password=(hidden)'));
check('list', str_contains($files->run($server, $alex, 'list_directory', ['path' => '/'], $proposed), 'eula.txt'));
check('no right: refused to the AI', str_starts_with($files->run($server, $lou, 'read_file', ['path' => '/eula.txt'], $proposed), 'Error: the user does not have the right'));
check('hidden value in an edit refused', str_contains($files->run($server, $alex, 'propose_change', ['path' => '/server.properties', 'summary' => 'x', 'edits' => [['search' => 'rcon.password=(hidden)', 'replace' => 'rcon.password=x']]], $proposed), 'hidden value'));
check('search not found said', str_contains($files->run($server, $alex, 'propose_change', ['path' => '/server.properties', 'summary' => 'x', 'edits' => [['search' => 'max-players=99', 'replace' => 'y']]], $proposed), 'not in the file'));
$result = $files->run($server, $alex, 'propose_change', ['path' => '/server.properties', 'summary' => 'Plus de joueurs', 'edits' => [['search' => "max-players=20\n", 'replace' => "max-players=50\n"]]], $proposed);
check('change prepared, nothing written', count($proposed) === 1 && str_contains($result, 'NOT applied') && str_contains($wings->files['/server.properties'], 'max-players=20'));
$change = $proposed[0];
check('CRLF kept in the change', $change->after === "motd=Hello\r\nmax-players=50\r\nrcon.password=hunter2\r\n" && json_decode($change->hunks, true)[0]['added'] === "max-players=50\n");
$files->run($server, $alex, 'create_file', ['path' => '/plugins/new.yml', 'summary' => 'Nouveau', 'content' => "a: 1\n"], $proposed);
check('new file prepared', count($proposed) === 2 && $proposed[1]->before === null && ! isset($wings->files['/plugins/new.yml']));
check('existing file cannot be created', str_contains($files->run($server, $alex, 'create_file', ['path' => '/eula.txt', 'summary' => 'x', 'content' => 'x'], $proposed), 'already exists'));

refused('apply needs the right', fn () => $files->apply($server, $sam, $change), 'forbidden');
$files->apply($server, $alex, $change);
check('applied', $change->refresh()->state === FileChange::APPLIED && str_contains($wings->files['/server.properties'], 'max-players=50'));
refused('applied twice refused', fn () => $files->apply($server, $alex, $change), 'change_done');
$wings->files['/server.properties'] .= "pvp=false\r\n";
try { $files->revert($server, $alex, $change, false); check('changed since: asked', false); } catch (ChangedSinceException) { check('changed since: asked', true); }
$files->revert($server, $alex, $change, true);
check('put back', $change->refresh()->state === FileChange::REVERTED && str_contains($wings->files['/server.properties'], 'max-players=20') && ! str_contains($wings->files['/server.properties'], 'pvp'));
$created = $proposed[1];
$files->apply($server, $alex, $created);
check('new file written', ($wings->files['/plugins/new.yml'] ?? null) === "a: 1\n");
$files->revert($server, $alex, $created, false);
check('new file put back = deleted', ! isset($wings->files['/plugins/new.yml']));
$proposed3 = [];
$files->run($server, $alex, 'propose_change', ['path' => '/eula.txt', 'summary' => 'eula', 'edits' => [['search' => 'eula=false', 'replace' => 'eula=true']]], $proposed3);
$wings->files['/eula.txt'] = 'eula=FALSE';
refused('file changed before apply', fn () => $files->apply($server, $alex, $proposed3[0]), 'file_changed');
check('history newest first', $files->history($server)->first()?->id === $proposed3[0]->id);

// ---- Groq ----
$groq = 'https://api.groq.com/openai/v1/chat/completions';
$wings->files['/eula.txt'] = 'eula=false';
$sent = [];
Http::fake(function ($request) use (&$sent) {
    $sent[] = $request->data();
    if (count($sent) === 1) {
        return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => [
            ['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'read_file', 'arguments' => '{"path":"/eula.txt"}']],
        ]]]]]);
    }
    if (count($sent) === 2) {
        return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [
            ['id' => 'c2', 'type' => 'function', 'function' => ['name' => 'propose_change', 'arguments' => json_encode(['path' => '/eula.txt', 'summary' => 'Accepter l’EULA', 'edits' => [['search' => 'eula=false', 'replace' => 'eula=true']]])]],
        ]]]]]);
    }
    return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Acceptez l’EULA : la modification est prête.']]]]);
});
$answer = $assistant->ask($server, $alex, [['role' => 'user', 'content' => 'Pourquoi mon serveur s’arrête ? mon mot de passe password=hunter2']]);
check('answered after two rounds of tools', $answer['answer'] === 'Acceptez l’EULA : la modification est prête.' && count($sent) === 3 && count($answer['changes']) === 1);
check('sent with the key and the model', collect(Http::recorded())->every(fn ($pair) => $pair[0]->url() === $groq && $pair[0]->hasHeader('Authorization', 'Bearer gsk_old_key_1234567890abcd')) && $sent[0]['model'] === 'openai/gpt-oss-120b' && $sent[0]['reasoning_effort'] === 'low');
check('secret of the question hidden', ! str_contains(json_encode($sent[0]), 'hunter2'));
check('tool result sent back', collect($sent[1]['messages'])->contains(fn ($m) => ($m['role'] ?? '') === 'tool' && $m['content'] === 'eula=false'));
check('nothing written by the AI', $wings->files['/eula.txt'] === 'eula=false');
check('one question counted', $assistant->remaining($alex) === 1);
$assistant->ask($server, $alex, [['role' => 'user', 'content' => 'encore']]);
refused('daily limit', fn () => $assistant->ask($server, $alex, [['role' => 'user', 'content' => 'encore']]), 'daily_limit');

Extensions::settings('mi-assistant')->set('daily', 0);
Http::swap(new Illuminate\Http\Client\Factory());
Http::fake([$groq => Http::response(['error' => ['message' => 'Invalid API Key']], 401)]);
refused('bad key said', fn () => $assistant->ask($server, $alex, [['role' => 'user', 'content' => 'x']]), 'bad_key');
Http::swap(new Illuminate\Http\Client\Factory());
Http::fake([$groq => Http::response(['error' => ['message' => 'Rate limit reached for model on tokens per day (TPD): Limit 100000, Used 99999. Please try again in 30m1s.']], 429)]);
try { $assistant->ask($server, $alex, [['role' => 'user', 'content' => 'x']]); check('daily limit of Groq said', false); } catch (DisplayException $e) { check('daily limit of Groq said', str_starts_with($e->getMessage(), trans('ext-mi-assistant::messages.errors.limit_day')) && str_contains($e->getMessage(), 'Limit 100000')); }
Http::swap(new Illuminate\Http\Client\Factory());
$tries = 0;
Http::fake(function () use (&$tries) { $tries++; return $tries === 1 ? Http::response(['error' => ['message' => 'Rate limit reached on tokens per minute (TPM). Please try again in 0.1s.']], 429) : Http::response(['choices' => [['message' => ['content' => 'OK']]]]); });
check('short wait of Groq: asked again', $assistant->ask($server, $alex, [['role' => 'user', 'content' => 'x']])['answer'] === 'OK' && $tries === 2);
Extensions::settings('mi-assistant')->set('model', 'bad/model');
Http::swap(new Illuminate\Http\Client\Factory());
Http::fake([$groq => Http::response(['error' => ['code' => 'model_not_found', 'message' => 'no']], 404)]);
refused('unknown model said', fn () => $assistant->ask($server, $alex, [['role' => 'user', 'content' => 'x']]), 'model');
Extensions::settings('mi-assistant')->set('model', 'openai/gpt-oss-120b');
Extensions::settings('mi-assistant')->set('audience', 'staff');
refused('staff only', fn () => $assistant->ask($server, $alex, [['role' => 'user', 'content' => 'x']]), 'unavailable');
Extensions::settings('mi-assistant')->set('audience', 'all');

// ---- Claude links ----
$claude = app(ClaudeController::class);
$asAlex = function (array $data = []) use ($alex): Request { $request = Request::create('/', 'POST', $data); $request->setUserResolver(fn () => $alex); return $request; };
$link = $claude->store($asAlex(['name' => 'Mon Claude', 'read_only' => false]))->getData(true)['data'];
check('link made, address shown once', preg_match('#^https://panel\.monsite\.fr/mcp/[A-Za-z0-9]{48}$#', $link['url']) === 1 && ! isset($claude->index($asAlex())->getData(true)['data'][0]['url']));
$token = substr($link['url'], -48);
check('only the hash kept', ClaudeConnection::query()->where('token_hash', hash('sha256', $token))->exists() && ! ClaudeConnection::query()->where('token_hash', $token)->exists());
$readLink = $claude->store($asAlex(['name' => 'Lecture', 'read_only' => true]))->getData(true)['data'];
$readToken = substr($readLink['url'], -48);

// ---- the connector ----
$mcp = app(McpController::class);
$rpc = function (string $token, array|string $body) use ($mcp) {
    $request = Request::create('/mcp/'.$token, 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], is_string($body) ? $body : json_encode($body));
    return $mcp->handle($request, $token);
};
$call = fn (string $token, string $tool, array $arguments = []) => $rpc($token, ['jsonrpc' => '2.0', 'id' => 9, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]])->getData(true)['result'];

check('unknown link refused', $rpc(str_repeat('a', 48), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->getStatusCode() === 401);
$init = $rpc($token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-03-26']])->getData(true);
check('initialize: protocol and instructions', $init['result']['protocolVersion'] === '2025-03-26' && str_contains($init['result']['instructions'], 'alex'));
check('notification: 202, nothing said', $rpc($token, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->getStatusCode() === 202);
check('bad JSON: parse error', $rpc($token, '{oops')->getData(true)['error']['code'] === -32700);
check('unknown method', $rpc($token, ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'nope'])->getData(true)['error']['code'] === -32601);
$tools = collect($rpc($token, ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list'])->getData(true)['result']['tools'])->pluck('name');
$readTools = collect($rpc($readToken, ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list'])->getData(true)['result']['tools'])->pluck('name');
check('tools: all for a full link, reading ones for a read-only link', $tools->count() === 11 && $readTools->count() === 6 && ! $readTools->contains('power'));
$batch = $rpc($token, [['jsonrpc' => '2.0', 'id' => 4, 'method' => 'ping'], ['jsonrpc' => '2.0', 'id' => 5, 'method' => 'ping']])->getData(true);
check('batch answered', count($batch) === 2 && $batch[1]['id'] === 5);
check('last use noted', ClaudeConnection::query()->where('token_hash', hash('sha256', $token))->value('last_used_at') !== null);

$list = $call($token, 'list_servers');
check('list_servers', ! $list['isError'] && str_contains($list['content'][0]['text'], 'Survie (identifier aaaaaaaa): Paper, running, CPU 37.5%, memory 512 MiB'));
check('server_status by name', str_contains($call($token, 'server_status', ['server' => 'survie'])['content'][0]['text'], 'Memory: 512 MiB / 2048 MiB'));
check('read_console', str_contains($call($token, 'read_console', ['server' => 'aaaaaaaa'])['content'][0]['text'], 'Could not load plugin'));
check('read_file hides secrets', str_contains($call($token, 'read_file', ['server' => 'aaaaaaaa', 'path' => '/server.properties'])['content'][0]['text'], 'rcon.password=(hidden)'));
$edit = $call($token, 'edit_file', ['server' => 'aaaaaaaa', 'path' => '/eula.txt', 'edits' => [['search' => 'eula=false', 'replace' => 'eula=true']]]);
check('edit_file writes at once, kept to undo', ! $edit['isError'] && $wings->files['/eula.txt'] === 'eula=true' && preg_match('/change id (\d+)/', $edit['content'][0]['text'], $m) === 1);
check('file_changes lists it', str_contains($call($token, 'file_changes', ['server' => 'aaaaaaaa'])['content'][0]['text'], "id {$m[1]}: /eula.txt"));
check('undo_file_change', ! $call($token, 'undo_file_change', ['server' => 'aaaaaaaa', 'change_id' => (int) $m[1]])['isError'] && $wings->files['/eula.txt'] === 'eula=false');
check('send_command', ! $call($token, 'send_command', ['server' => 'aaaaaaaa', 'command' => 'say salut'])['isError'] && $wings->commands === ['say salut']);
check('power', ! $call($token, 'power', ['server' => 'aaaaaaaa', 'action' => 'restart'])['isError'] && $wings->signals === ['restart']);
check('bad power action', $call($token, 'power', ['server' => 'aaaaaaaa', 'action' => 'explode'])['isError']);
$refusedEdit = $call($readToken, 'edit_file', ['server' => 'aaaaaaaa', 'path' => '/eula.txt', 'edits' => [['search' => 'eula=false', 'replace' => 'eula=true']]]);
check('read-only link cannot change', $refusedEdit['isError'] && str_contains($refusedEdit['content'][0]['text'], 'read only') && $wings->files['/eula.txt'] === 'eula=false');

// Lou has no right on the server; Sam may only read.
$louLink = ClaudeConnection::query()->create(['user_id' => 3, 'name' => 'x', 'token_hash' => hash('sha256', $louToken = str_repeat('L', 48)), 'read_only' => false]);
check('server of someone else not found', str_contains($call($louToken, 'server_status', ['server' => 'aaaaaaaa'])['content'][0]['text'], 'No server "aaaaaaaa"'));
check('no server listed', $call($louToken, 'list_servers')['content'][0]['text'] === 'This account has no server.');
ClaudeConnection::query()->create(['user_id' => 2, 'name' => 'x', 'token_hash' => hash('sha256', $samToken = str_repeat('S', 48)), 'read_only' => false]);
check('sub-user sees the server', str_contains($call($samToken, 'list_servers')['content'][0]['text'], 'Survie'));
check('sub-user without the right cannot send', str_contains($call($samToken, 'send_command', ['server' => 'aaaaaaaa', 'command' => 'op sam'])['content'][0]['text'], 'control.console') && $wings->commands === ['say salut']);
check('sub-user without the right cannot edit', $call($samToken, 'edit_file', ['server' => 'aaaaaaaa', 'path' => '/eula.txt', 'edits' => [['search' => 'eula=false', 'replace' => 'x']]])['isError'] && $wings->files['/eula.txt'] === 'eula=false');

$claude->delete($asAlex(), (int) $link['id']);
check('deleted link refused at once', $rpc($token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->getStatusCode() === 401);
for ($i = 0; $i < 9; $i++) { $claude->store($asAlex(['name' => 'n'.$i, 'read_only' => true])); }
refused('ten links at most', fn () => $claude->store($asAlex(['name' => 'one more', 'read_only' => true])), 'too_many_links');

echo "{$passes} passed, {$fails} failed\n";
exit($fails > 0 ? 1 : 0);
