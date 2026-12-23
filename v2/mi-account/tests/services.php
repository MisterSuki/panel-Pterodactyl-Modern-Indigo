<?php
// Exercises the account extension against a Pterodactyl 2.0 checkout, on an in-memory SQLite database (never a real
// one): php tests/services.php /path/to/panel  (on Windows, set OPENSSL_CONF for the EC keys)
// The passkeys are checked with a real WebAuthn exchange signed by a P-256 key made here.
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:'); putenv('CACHE_STORE=array'); putenv('QUEUE_CONNECTION=sync'); putenv('SESSION_DRIVER=array'); putenv('MAIL_MAILER=array');
$_ENV['DB_CONNECTION'] = 'sqlite'; $_ENV['DB_DATABASE'] = ':memory:'; $_ENV['CACHE_STORE'] = 'array'; $_ENV['QUEUE_CONNECTION'] = 'sync'; $_ENV['SESSION_DRIVER'] = 'array'; $_ENV['MAIL_MAILER'] = 'array';
$panel = $argv[1];
require $panel.'/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'ModernIndigo\\Account\\')) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('ModernIndigo\\Account\\'))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$app = require $panel.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false, 'app.url' => 'https://panel.monsite.fr', 'recaptcha.enabled' => false]);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Notification, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ModernIndigo\Account\Http\Controllers\{ImpersonationController, PasskeyController, PasskeyLoginController, PresenceController, RegisterController};
use ModernIndigo\Account\Models\Passkey;
use ModernIndigo\Account\Services\{Impersonation, Passkeys, Presence};
use Pterodactyl\Contracts\Users\{CompletesLogins, CreatesUsers};
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\User;

Notification::fake();
$checks = [];
$check = function (string $name, bool $ok) use (&$checks) { $checks[] = [$name, $ok]; };
$fails = function (callable $fn, string $needle = ''): bool {
    try { $fn(); } catch (DisplayException $e) { return $needle === '' || str_contains($e->getMessage(), $needle); } catch (ValidationException) { return $needle === '' || $needle === 'validation'; } catch (Symfony\Component\HttpKernel\Exception\HttpException) { return $needle === '' || $needle === 'http'; } catch (Illuminate\Database\Eloquent\ModelNotFoundException) { return $needle === ''; }
    return false;
};

Schema::create('users', function (Blueprint $t) { $t->increments('id'); $t->string('external_id')->nullable(); $t->char('uuid', 36)->nullable(); $t->string('username')->unique(); $t->string('email')->unique(); $t->string('name_first')->nullable(); $t->string('name_last')->nullable(); $t->string('password'); $t->string('remember_token')->nullable(); $t->string('language')->default('en'); $t->boolean('root_admin')->default(false); $t->boolean('use_totp')->default(false); $t->text('totp_secret')->nullable(); $t->timestamp('totp_authenticated_at')->nullable(); $t->boolean('gravatar')->default(true); $t->string('avatar')->nullable(); $t->timestamps(); });
Schema::create('settings', function (Blueprint $t) { $t->increments('id'); $t->string('key')->unique(); $t->text('value'); });
Schema::create('extension_settings', function (Blueprint $t) { $t->increments('id'); $t->string('extension'); $t->string('key'); $t->string('scope')->default('global'); foreach (['user', 'server', 'node', 'egg', 'location', 'mount', 'database_host'] as $s) { $t->unsignedInteger($s.'_id')->nullable(); } $t->boolean('is_secret')->default(false); $t->text('value')->nullable(); $t->timestamps(); $t->unique(['extension', 'scope', 'key']); });
Schema::create('extension_field_values', function (Blueprint $t) { $t->increments('id'); $t->string('extension')->nullable(); $t->string('key')->nullable(); $t->string('subject_type')->nullable(); $t->unsignedInteger('subject_id')->nullable(); $t->text('value')->nullable(); $t->timestamps(); });
Schema::create('servers', function (Blueprint $t) { $t->increments('id'); $t->string('uuid'); $t->string('uuidShort'); $t->unsignedInteger('node_id')->default(1); $t->string('name'); $t->unsignedInteger('owner_id'); $t->unsignedInteger('allocation_id')->nullable(); $t->timestamps(); });
Schema::create('subusers', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('user_id'); $t->unsignedInteger('server_id'); $t->json('permissions')->nullable(); $t->timestamps(); });
Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->uuid('batch')->nullable(); $t->string('event'); $t->string('ip')->nullable(); $t->text('description')->nullable(); $t->string('actor_type')->nullable(); $t->unsignedBigInteger('actor_id')->nullable(); $t->unsignedInteger('api_key_id')->nullable(); $t->json('properties')->nullable(); $t->timestamp('timestamp')->useCurrent(); });
Schema::create('activity_log_subjects', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('activity_log_id'); $t->string('subject_type'); $t->unsignedBigInteger('subject_id'); });
Schema::create('password_resets', function (Blueprint $t) { $t->string('email'); $t->string('token'); $t->timestamp('created_at')->nullable(); });
Schema::create('password_reset_tokens', function (Blueprint $t) { $t->string('email')->primary(); $t->string('token'); $t->timestamp('created_at')->nullable(); });
DB::table('settings')->insert(['key' => 'settings::pterodactyl:auth:registration', 'value' => 'true']);
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) { (require $file)->up(); }
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) { (require $file)->up(); }
$settings = Extensions::settings('mi-account');
$check('tables made, 1.x registration switch taken', Schema::hasTable('user_passkeys') && Schema::hasTable('mi_presence') && $settings->get('registration') === true);

$make = fn (array $a) => User::query()->forceCreate(array_merge(['uuid' => (string) Str::uuid(), 'name_first' => 'A', 'name_last' => 'B', 'password' => 'secret-password'], $a));
$root = $make(['username' => 'root', 'email' => 'root@monsite.fr', 'root_admin' => true]);
$root2 = $make(['username' => 'root2', 'email' => 'root2@monsite.fr', 'root_admin' => true]);
$alex = $make(['username' => 'alex', 'email' => 'alex@monsite.fr']);
$sam = $make(['username' => 'sam', 'email' => 'sam@monsite.fr']);

// A request of the panel with its session.
$request = function (string $path, string $method = 'GET', array $data = [], ?User $user = null): Request {
    $r = Request::create('https://panel.monsite.fr'.$path, $method, $data);
    $session = app('session')->driver();
    $r->setLaravelSession($session);
    app()->instance('request', $r);
    if ($user) { Auth::guard('web')->setUser($user); }
    $r->setUserResolver(fn () => Auth::guard('web')->user());
    return $r;
};
$b64 = fn (string $bytes) => Passkeys::encode($bytes);

// ---- Passkeys: a real exchange with a P-256 key.
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$der = base64_decode(preg_replace('/-----[^-]+-----|\s/', '', openssl_pkey_get_details($key)['key']));
$credential = random_bytes(32);
$passkeysCtl = app(PasskeyController::class);
$r = $request('/api/client/extensions/mi-account/passkeys/options', 'POST', [], $alex);
$options = $passkeysCtl->options($r)->getData(true);
$check('passkey options: this site, the user, a challenge', $options['rp']['id'] === 'panel.monsite.fr' && $options['user']['name'] === 'alex@monsite.fr' && strlen($options['challenge']) > 40);
$client = json_encode(['type' => 'webauthn.create', 'challenge' => $options['challenge'], 'origin' => 'https://panel.monsite.fr', 'crossOrigin' => false]);
$auth = hash('sha256', 'panel.monsite.fr', true).chr(0x45).pack('N', 0).str_repeat("\0", 16).pack('n', strlen($credential)).$credential;
$created = $passkeysCtl->store($request('/x', 'POST', ['name' => 'iPhone', 'id' => $b64($credential), 'client_data' => $b64($client), 'authenticator_data' => $b64($auth), 'public_key' => $b64($der), 'algorithm' => -7, 'transports' => ['internal', 'bogus']], $alex))->getData(true)['data'];
$check('passkey added', count($created) === 1 && $created[0]['name'] === 'iPhone' && Passkey::query()->value('transports') === 'internal');
$check('the same challenge cannot be used twice', $fails(fn () => $passkeysCtl->store($request('/x', 'POST', ['id' => $b64($credential), 'client_data' => $b64($client), 'authenticator_data' => $b64($auth), 'public_key' => $b64($der), 'algorithm' => -7], $alex)), 'expired'));

Auth::guard('web')->logout();
$loginCtl = app(PasskeyLoginController::class);
$assert = function (int $counter, string $origin = 'https://panel.monsite.fr', mixed $keyPem = null) use ($request, $loginCtl, $b64, $key, $credential) {
    $options = $loginCtl->options($request('/passkey/options', 'POST'))->getData(true);
    $client = json_encode(['type' => 'webauthn.get', 'challenge' => $options['challenge'], 'origin' => $origin]);
    $auth = hash('sha256', 'panel.monsite.fr', true).chr(0x05).pack('N', $counter);
    openssl_sign($auth.hash('sha256', $client, true), $signature, $keyPem ?? $key, OPENSSL_ALGO_SHA256);
    return $loginCtl->login($request('/passkey/login', 'POST', ['id' => $b64($credential), 'client_data' => $b64($client), 'authenticator_data' => $b64($auth), 'signature' => $b64($signature)]), app(CompletesLogins::class))->getData(true)['data'];
};
$result = $assert(1);
$check('signed in with the passkey, without a second code', $result['complete'] === true && Auth::guard('web')->id() === $alex->id && Passkey::query()->value('last_used_at') !== null);
$check('a counter that did not go up is refused (copied key)', $fails(fn () => $assert(1), 'could not be verified'));
$check('another site is refused', $fails(fn () => $assert(5, 'https://evil.example'), 'another site'));
$other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$check('a signature by another key is refused', $fails(fn () => $assert(6, 'https://panel.monsite.fr', $other), 'could not be verified'));
$settings->set('passkeys', false);
$check('passkeys turned off: refused', $fails(fn () => $loginCtl->options($request('/passkey/options', 'POST')), 'turned off'));
$settings->set('passkeys', true);
$id = Passkey::query()->value('id');
$check('someone else cannot remove it', $fails(fn () => $passkeysCtl->destroy($request('/x', 'DELETE', [], $sam), (int) $id)) || Passkey::query()->count() === 1);
$passkeysCtl->destroy($request('/x', 'DELETE', [], $alex), (int) $id);
$check('removed by its owner', Passkey::query()->count() === 0);

// ---- Registration.
Auth::guard('web')->logout();
$register = app(RegisterController::class);
$new = ['username' => ' Nouveau ', 'email' => 'NEW@monsite.fr', 'name_first' => 'Nou', 'name_last' => 'Veau', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'];
$data = $register->store($request('/register', 'POST', $new), app(CreatesUsers::class), app(CompletesLogins::class))->getData(true)['data'];
$made = User::query()->where('username', 'nouveau')->first();
$check('an account made, signed in, not an admin', $made instanceof User && $made->email === 'new@monsite.fr' && ! $made->root_admin && $data['complete'] === true && Auth::guard('web')->id() === $made->id);
Auth::guard('web')->logout();
$check('a username already taken is refused', $fails(fn () => $register->store($request('/register', 'POST', array_merge($new, ['email' => 'x@monsite.fr'])), app(CreatesUsers::class), app(CompletesLogins::class)), 'validation'));
$check('root_admin cannot be slipped in', ! User::query()->where('email', 'y@monsite.fr')->exists() && (function () use ($register, $request, $new) { try { $register->store($request('/register', 'POST', array_merge($new, ['username' => 'sneaky', 'email' => 'y@monsite.fr', 'root_admin' => 1])), app(CreatesUsers::class), app(CompletesLogins::class)); } catch (Throwable) {} return User::query()->where('email', 'y@monsite.fr')->value('root_admin') == false; })());
Auth::guard('web')->logout();
$settings->set('registration', false);
$check('registration off: refused', $fails(fn () => $register->store($request('/register', 'POST', array_merge($new, ['username' => 'other', 'email' => 'o@monsite.fr'])), app(CreatesUsers::class), app(CompletesLogins::class)), 'disabled'));

// ---- Impersonation.
$imp = app(ImpersonationController::class);
$r = $request('/api/admin/extensions/mi-account/users/'.$alex->id.'/impersonate', 'POST', [], $root);
$imp->start($r, $alex->id);
$check('the administrator is signed in as the user', Auth::guard('web')->id() === $alex->id && $r->session()->get(Impersonation::SESSION) === $root->id && $r->session()->get('password_hash_web') !== null);
$status = $imp->status($request('/x', 'GET'))->getData(true);
$check('the top bar knows it, and who', $status['active'] === true && $status['admin'] === 'root');
$check('the user cannot open another account from there', $fails(fn () => $imp->start($request('/x', 'POST'), $sam->id)));
$back = $imp->stop($request('/x', 'POST'))->getData(true);
$check('back to the administrator, on the page of the user', Auth::guard('web')->id() === $root->id && $back['redirect'] === '/panel/users/'.$alex->id && ! app('session')->driver()->has(Impersonation::SESSION));
$check('another root administrator cannot be opened', $fails(fn () => $imp->start($request('/x', 'POST', [], $root), $root2->id), 'another root'));
$check('not one\'s own account', $fails(fn () => $imp->start($request('/x', 'POST', [], $root), $root->id), 'own account'));
$imp->start($request('/x', 'POST', [], $root), $sam->id);
User::query()->where('id', $root->id)->update(['root_admin' => false]);
$back = $imp->stop($request('/x', 'POST'))->getData(true);
$check('an administrator who is no longer one: the session simply ends', $back['redirect'] === '/auth/login' && Auth::guard('web')->id() === null);
User::query()->where('id', $root->id)->update(['root_admin' => true]);

// ---- Presence.
$presence = app(Presence::class);
$sid = DB::table('servers')->insertGetId(['uuid' => (string) Str::uuid(), 'uuidShort' => 'abcd1234', 'name' => 'Survie', 'owner_id' => $alex->id]);
$presence->record($alex, '/server/abcd1234/files');
$presence->record($sam, '/server/abcd1234');
$presence->record($root, '/account/support');
$online = collect($presence->online())->keyBy('username');
$check('who is on the panel, and where', $online['alex']['page'] === 'files' && $online['alex']['server'] === 'Survie' && $online['root']['page'] === 'support');
$check('a server that is not theirs is never named', $online['sam']['page'] === 'console' && $online['sam']['server'] === null);
DB::table('mi_presence')->where('user_id', $sam->id)->update(['seen_at' => now()->subMinutes(5)]);
$check('someone who left is no longer listed, and seen minutes ago', ! collect($presence->online())->contains('username', 'sam') && $presence->of($sam)['online'] === false && $presence->of($sam)['seconds'] >= 290);
$check('pages told apart', $presence->resolve('/')['page'] === 'dashboard' && $presence->resolve('/panel/users')['page'] === 'admin' && $presence->resolve('/account/files')['page'] === 'files' && $presence->resolve('/server/abcd1234/extensions/mi-notify/alerts')['page'] === 'alerts');
$data = app(PresenceController::class)->user($alex->id)->getData(true);
$check('the page of a user in the administration', $data['online'] === true && $data['server'] === 'Survie');

$failed = 0;
foreach ($checks as [$name, $ok]) { echo ($ok ? 'ok   ' : 'FAIL '), $name, "\n"; $failed += $ok ? 0 : 1; }
echo $failed === 0 ? 'ALL OK ('.count($checks).")\n" : "$failed FAILED\n";
exit($failed === 0 ? 0 : 1);
