<?php
// Exercises the support services against a Pterodactyl 2.0 checkout, on an in-memory SQLite database (never a real one):
//   php tests/services.php /path/to/panel
// Nothing talks to Discord or Wings: those are replaced by fakes.
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:'); putenv('CACHE_STORE=array'); putenv('QUEUE_CONNECTION=sync'); putenv('SESSION_DRIVER=array');
$_ENV['DB_CONNECTION'] = 'sqlite'; $_ENV['DB_DATABASE'] = ':memory:'; $_ENV['CACHE_STORE'] = 'array'; $_ENV['QUEUE_CONNECTION'] = 'sync';
$panel = $argv[1];
require $panel.'/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'ModernIndigo\\Support\\')) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('ModernIndigo\\Support\\'))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$app = require $panel.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false, 'app.url' => 'https://panel.monsite.fr']);
app('translator')->addNamespace('ext-mi-support', __DIR__.'/../resources/lang');

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use ModernIndigo\Support\Http\Controllers\DiscordInteractionController;
use ModernIndigo\Support\Models\{DiscordLink, Ticket};
use ModernIndigo\Support\Services\{DiscordBot, DiscordInteractions, SupportSettings, TicketService, TicketTranscript};
use Pterodactyl\Contracts\Servers\{ReadsServerState, SendsServerPower};
use Pterodactyl\Data\ServerState;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\{Server, User};

$fails = 0; $passes = 0;
function check(string $label, bool $ok): void { global $fails, $passes; if ($ok) { $passes++; } else { $fails++; echo "FAIL $label\n"; } }

// ---- the tables of the panel, as a 1.x panel with tickets and Discord columns would have them ----
Schema::create('users', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('username'); $t->string('email'); $t->boolean('root_admin')->default(false); $t->string('password')->default(''); $t->string('language')->default('en'); $t->string('avatar')->nullable(); $t->boolean('use_totp')->default(false); $t->string('discord_id')->nullable(); $t->string('discord_username')->nullable(); $t->timestamps(); });
Schema::create('servers', function (Blueprint $t) { $t->increments('id'); $t->string('uuid'); $t->string('uuidShort'); $t->unsignedInteger('node_id')->default(1); $t->string('name'); $t->unsignedInteger('owner_id'); $t->unsignedInteger('egg_id')->default(1); $t->unsignedInteger('allocation_id')->nullable(); $t->string('status')->nullable(); $t->integer('memory')->default(1024); $t->timestamps(); });
Schema::create('allocations', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('node_id')->default(1); $t->string('ip')->default('203.0.113.42'); $t->text('ip_alias')->nullable(); $t->integer('port')->default(25565); $t->unsignedInteger('server_id')->nullable(); $t->timestamps(); });
Schema::create('subusers', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('user_id'); $t->unsignedInteger('server_id'); $t->json('permissions')->nullable(); $t->timestamps(); });
Schema::create('settings', function (Blueprint $t) { $t->increments('id'); $t->string('key')->unique(); $t->text('value'); });
Schema::create('extension_settings', function (Blueprint $t) { $t->increments('id'); $t->string('extension'); $t->string('key'); $t->string('scope')->default('global'); foreach (['user', 'server', 'node', 'egg', 'location', 'mount', 'database_host'] as $s) { $t->unsignedInteger($s.'_id')->nullable(); } $t->boolean('is_secret')->default(false); $t->text('value')->nullable(); $t->timestamps(); $t->unique(['extension', 'scope', 'key']); });
Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->uuid('batch')->nullable(); $t->string('event'); $t->string('ip')->nullable(); $t->text('description')->nullable(); $t->string('actor_type')->nullable(); $t->unsignedBigInteger('actor_id')->nullable(); $t->unsignedInteger('api_key_id')->nullable(); $t->json('properties')->nullable(); $t->timestamp('timestamp')->useCurrent(); });
Schema::create('activity_log_subjects', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('activity_log_id'); $t->string('subject_type'); $t->unsignedBigInteger('subject_id'); });

$keys = sodium_crypto_sign_keypair();
$publicKey = bin2hex(sodium_crypto_sign_publickey($keys));
DB::table('users')->insert([
    ['id' => 1, 'username' => 'alex', 'email' => 'alex@monsite.fr', 'root_admin' => false, 'discord_id' => '111111111111', 'discord_username' => 'alex_d'],
    ['id' => 2, 'username' => 'sam', 'email' => 'sam@monsite.fr', 'root_admin' => false, 'discord_id' => null, 'discord_username' => null],
    ['id' => 3, 'username' => 'admin', 'email' => 'admin@monsite.fr', 'root_admin' => true, 'discord_id' => null, 'discord_username' => null],
]);
DB::table('settings')->insert([
    ['key' => 'pterodactyl:auth:discord:enabled', 'value' => 'true'],
    ['key' => 'pterodactyl:auth:discord:client_id', 'value' => '123456789012345678'],
    ['key' => 'pterodactyl:auth:discord:client_secret', 'value' => Crypt::encryptString('discord-secret')],
    ['key' => 'discord_bot:public_key', 'value' => $publicKey],
    ['key' => 'discord_bot:token', 'value' => Crypt::encryptString('bot-token')],
]);
// A 1.x ticket that has to stay.
Schema::create('tickets', function (Blueprint $t) { $t->id(); $t->unsignedInteger('user_id'); $t->unsignedInteger('server_id')->nullable(); $t->string('subject'); $t->string('category')->default('general'); $t->string('priority')->default('normal'); $t->string('status')->default('open'); $t->unsignedInteger('assigned_to')->nullable(); $t->unsignedBigInteger('user_read_id')->default(0); $t->dateTime('last_message_at')->nullable(); $t->dateTime('closed_at')->nullable(); $t->unsignedInteger('closed_by')->nullable(); $t->timestamps(); });
DB::table('tickets')->insert(['id' => 50, 'user_id' => 2, 'subject' => 'Old one', 'status' => 'closed', 'created_at' => now(), 'updated_at' => now()]);

// ---- the migrations of the extension ----
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) { (require $file)->up(); }
check('tables made', Schema::hasTable('ticket_messages') && Schema::hasTable('mi_discord_links'));
check('1.x ticket kept', Ticket::query()->find(50)?->subject === 'Old one');
check('1.x Discord link imported', DiscordLink::query()->find(1)?->discord_id === '111111111111' && DiscordLink::query()->count() === 1);
$settings = app(SupportSettings::class);
check('settings imported: login', $settings->loginEnabled() === true && $settings->clientId() === '123456789012345678');
check('settings imported: secret decrypted', $settings->clientSecret() === 'discord-secret' && $settings->botToken() === 'bot-token');
check('settings imported: secret stored encrypted', DB::table('extension_settings')->where('key', 'bot_token')->value('is_secret') == 1);
check('bot application falls back to the client id', $settings->botApplicationId() === '123456789012345678');
check('registration off by default', $settings->registerEnabled() === false);
(require glob(__DIR__.'/../database/migrations/*import_settings.php')[0])->up();
check('import runs twice safely', $settings->clientSecret() === 'discord-secret');

DB::table('allocations')->insert(['id' => 1, 'server_id' => 10, 'port' => 25565]);
DB::table('servers')->insert([
    ['id' => 10, 'uuid' => 'uuid-alex-1', 'uuidShort' => 'aaaa1111', 'name' => 'Survie *alex*', 'owner_id' => 1, 'allocation_id' => 1, 'status' => null],
    ['id' => 11, 'uuid' => 'uuid-sam-1', 'uuidShort' => 'bbbb2222', 'name' => 'Sam', 'owner_id' => 2, 'allocation_id' => null, 'status' => null],
]);
$alex = User::query()->findOrFail(1); $sam = User::query()->findOrFail(2); $admin = User::query()->findOrFail(3);

Http::fake(['discord.com/api/v10/users/@me/channels' => Http::response(['id' => '999']), 'discord.com/api/v10/channels/*' => Http::response(['id' => '1']), '*' => Http::response([], 200)]);

// ---- tickets ----
$tickets = app(TicketService::class);
$ticket = $tickets->open($alex, '  Mon serveur ne démarre pas  ', 'technical', 10, "Bonjour,\r\nil plante.", 'high');
check('ticket opened', $ticket->status === Ticket::OPEN && $ticket->subject === 'Mon serveur ne démarre pas' && $ticket->priority === 'high');
check('first message read by its author', $ticket->user_read_id === $ticket->messages()->first()->id && $tickets->unreadCount($alex) === 0);
check('line endings cleaned', $ticket->messages()->first()->body === "Bonjour,\nil plante.");
try { $tickets->open($alex, 'x', 'general', 11, 'y'); check('cannot link another person\'s server', false); } catch (DisplayException) { check('cannot link another person\'s server', true); }
try { $tickets->open($alex, 'x', 'general', null, '   '); check('empty message refused', false); } catch (DisplayException) { check('empty message refused', Ticket::query()->where('user_id', 1)->count() === 1); }
try { $tickets->reply($ticket, $alex, 'note', false, true); check('only staff writes notes', false); } catch (DisplayException) { check('only staff writes notes', true); }

$note = $tickets->reply($ticket, $admin, 'Le node est plein', true, true);
check('note keeps the ticket open', $ticket->refresh()->status === Ticket::OPEN && $ticket->assigned_to === null);
check('note hidden from the client', $tickets->messagesAfter($ticket, 0, false)->count() === 1 && $tickets->messagesAfter($ticket, 0, true)->count() === 2);
check('note is not unread', $tickets->unreadCount($alex) === 0);
check('no message for a note', count(Http::recorded()) === 0);

$answer = $tickets->reply($ticket, $admin, 'On regarde ça.', true);
check('staff answer: answered and taken', $ticket->refresh()->status === Ticket::ANSWERED && $ticket->assigned_to === 3);
check('staff answer is unread', $tickets->unreadCount($alex) === 1);
check('Discord told the client', collect(Http::recorded())->contains(fn ($pair) => str_contains($pair[0]->url(), '/channels/999/messages') && str_contains(stripslashes($pair[0]->body()), '/account/support/'.$ticket->id)));
check('messages after', $tickets->messagesAfter($ticket, $note->id, false)->pluck('id')->all() === [$answer->id]);
$tickets->markRead($ticket, $answer->id);
check('read', $tickets->unreadCount($alex) === 0);
$tickets->markRead($ticket, 1);
check('read never goes back', $ticket->refresh()->user_read_id === $answer->id);

$tickets->reply($ticket, $alex, 'Merci', false);
check('client answer opens it again', $ticket->refresh()->status === Ticket::OPEN);
$present = $tickets->presentMessage($answer->load('author'), 1);
check('message shown', $present['staff'] === true && $present['mine'] === false && $present['author'] === 'admin');

$tickets->close($ticket, $alex);
check('closed', $ticket->refresh()->isClosed() && $ticket->closed_by === 1);
try { $tickets->reply($ticket, $alex, 'encore', false); check('closed ticket refuses answers', false); } catch (DisplayException) { check('closed ticket refuses answers', true); }
$tickets->reopen($ticket);
check('reopened', $ticket->refresh()->status === Ticket::OPEN && $ticket->closed_at === null);

$tickets->update($ticket, $admin, ['priority' => 'urgent', 'assigned_to' => null, 'status' => 'closed']);
check('staff update', $ticket->refresh()->priority === 'urgent' && $ticket->assigned_to === null && $ticket->isClosed() && $ticket->closed_by === 3);
try { $tickets->update($ticket, $admin, ['assigned_to' => 1]); check('only admins take tickets', false); } catch (DisplayException) { check('only admins take tickets', true); }
try { $tickets->update($ticket, $admin, ['priority' => 'whenever']); check('unknown priority refused', false); } catch (DisplayException) { check('unknown priority refused', true); }

for ($i = 0; $i < TicketService::MAX_OPEN_TICKETS; $i++) { $tickets->open($sam, 'Ticket '.$i, 'general', null, 'x'); }
try { $tickets->open($sam, 'Encore', 'general', null, 'x'); check('open tickets limited', false); } catch (DisplayException) { check('open tickets limited', true); }
check('admin not limited', $tickets->open($admin, 'Admin', 'other', 11, 'x')->server_id === 11);

// ---- transcripts ----
$transcript = app(TicketTranscript::class);
$text = $transcript->text($ticket, false, 'fr');
check('transcript in French', str_contains($text, 'Ticket n°'.$ticket->id) && str_contains($text, 'Urgente'));
check('transcript hides notes from the client', ! str_contains($text, 'Le node est plein') && ! str_contains($text, 'alex@monsite.fr'));
$staffText = $transcript->text($ticket, true, 'en');
check('staff transcript has notes and email', str_contains($staffText, 'Internal note - admin') && str_contains($staffText, 'alex@monsite.fr'));
$html = $transcript->html($ticket, false, 'en');
check('html transcript escapes', str_contains($html, '<!DOCTYPE html>') && str_contains($html, 'On regarde ça.') && ! str_contains($html, 'Le node est plein'));
check('transcript file name', $transcript->filename($ticket, 'txt') === 'ticket-'.$ticket->id.'-transcript.txt');

// ---- the bot ----
$app->instance(ReadsServerState::class, new class implements ReadsServerState {
    public function read(Server $server): ServerState { return ServerState::fromDaemon(['state' => 'running', 'utilization' => ['memory_bytes' => 512 * 1048576, 'cpu_absolute' => 12.5, 'disk_bytes' => 2 * 1073741824, 'uptime' => 3_600_000]]); }
});
$power = new class implements SendsServerPower {
    public array $sent = [];
    public function send(Server $server, string $signal): void { $this->sent[] = $server->uuidShort.':'.$signal; }
};
$app->instance(SendsServerPower::class, $power);
$bot = app(DiscordInteractions::class);
$from = fn (string $id) => ['member' => ['user' => ['id' => $id]], 'locale' => 'fr'];

check('ping', $bot->handle(['type' => 1]) === ['type' => 1]);
$reply = $bot->handle(['type' => 2, 'data' => ['name' => 'servers']] + $from('222'));
check('unknown Discord account told to link', str_contains(json_encode($reply, JSON_UNESCAPED_UNICODE), 'pas lié') && ($reply['data']['flags'] & DiscordBot::FLAG_EPHEMERAL) > 0);
$reply = json_encode($bot->handle(['type' => 2, 'data' => ['name' => 'servers']] + $from('111111111111')), JSON_UNESCAPED_UNICODE);
check('server list: own servers only', str_contains($reply, 'Survie') && ! str_contains($reply, 'Sam'));
check('server list escapes Discord formatting', str_contains($reply, '\\\\*alex\\\\*'));
$reply = $bot->handle(['type' => 4, 'data' => ['name' => 'status', 'options' => [['name' => 'server', 'value' => 'sur', 'focused' => true]]]] + $from('111111111111'));
check('autocomplete', $reply['type'] === 8 && $reply['data']['choices'] === [['name' => 'Survie *alex*', 'value' => 'aaaa1111']]);
$reply = json_encode($bot->handle(['type' => 2, 'data' => ['name' => 'status', 'options' => [['name' => 'server', 'value' => 'aaaa1111']]]] + $from('111111111111')), JSON_UNESCAPED_UNICODE);
check('status card', str_contains($reply, 'En marche') && str_contains($reply, '203.0.113.42:25565') && str_contains($reply, 'p:stop:aaaa1111') && str_contains($reply, '512 MiB'));
$reply = json_encode($bot->handle(['type' => 2, 'data' => ['name' => 'status', 'options' => [['name' => 'server', 'value' => 'bbbb2222']]]] + $from('111111111111')), JSON_UNESCAPED_UNICODE);
check('someone else\'s server not found', str_contains($reply, 'introuvable'));
$bot->handle(['type' => 2, 'data' => ['name' => 'restart', 'options' => [['name' => 'server', 'value' => 'aaaa1111']]]] + $from('111111111111'));
check('restart sent', $power->sent === ['aaaa1111:restart']);
check('restart logged', DB::table('activity_logs')->where('event', 'server:power.restart')->exists());
$reply = $bot->handle(['type' => 3, 'data' => ['custom_id' => 'p:stop:aaaa1111']] + $from('111111111111'));
check('button stops and updates the card', $power->sent === ['aaaa1111:restart', 'aaaa1111:stop'] && $reply['type'] === 7);
$reply = $bot->handle(['type' => 3, 'data' => ['custom_id' => 'p:start:bbbb2222']] + $from('111111111111'));
check('button on someone else\'s server refused', count($power->sent) === 2);
Server::query()->whereKey(10)->update(['status' => 'suspended']);
$reply = json_encode($bot->handle(['type' => 2, 'data' => ['name' => 'start', 'options' => [['name' => 'server', 'value' => 'aaaa1111']]]] + $from('111111111111')), JSON_UNESCAPED_UNICODE);
check('suspended server not started', str_contains($reply, 'indisponible') && count($power->sent) === 2);

// ---- the signature Discord puts on every call ----
$controller = new DiscordInteractionController();
$call = function (string $body, ?string $timestamp = null, ?string $signWith = null) use ($controller, $keys, $settings, $bot) {
    $timestamp ??= (string) time();
    $signature = bin2hex(sodium_crypto_sign_detached($timestamp.($signWith ?? $body), sodium_crypto_sign_secretkey($keys)));
    $request = Request::create('/discord/interactions', 'POST', [], [], [], ['HTTP_X_SIGNATURE_ED25519' => $signature, 'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp, 'CONTENT_TYPE' => 'application/json'], $body);
    return $controller($request, $settings, $bot);
};
check('signed ping answered', $call('{"type":1}')->getStatusCode() === 200 && $call('{"type":1}')->getContent() === '{"type":1}');
check('changed body refused', $call('{"type":1}', null, '{"type":2}')->getStatusCode() === 401);
check('old call refused', $call('{"type":1}', (string) (time() - 600))->getStatusCode() === 401);
check('unsigned call refused', $controller(Request::create('/discord/interactions', 'POST', [], [], [], [], '{"type":1}'), $settings, $bot)->getStatusCode() === 401);

// ---- the bot's messages ----
$card = DiscordBot::card('Titre', ['a', 'b'], 'success', [DiscordBot::button('Go', 'x')]);
check('card', $card['type'] === 17 && $card['accent_color'] === DiscordBot::COLORS['success'] && end($card['components'])['type'] === 1);
check('links must be https', DiscordBot::link('x', 'http://monsite.fr') === null && DiscordBot::link('x', 'https://monsite.fr') !== null);

echo "\n$passes passed, $fails failed\n";
exit($fails > 0 ? 1 : 0);
