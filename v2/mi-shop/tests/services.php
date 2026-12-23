<?php
// Exercises the shop services against a Pterodactyl 2.0 checkout, on an in-memory SQLite database (never a real one):
//   php tests/services.php /path/to/panel
// The servers are never really made: what talks to Wings is replaced by fakes.
putenv('DB_CONNECTION=sqlite'); putenv('DB_DATABASE=:memory:'); putenv('CACHE_STORE=array'); putenv('QUEUE_CONNECTION=sync'); putenv('SESSION_DRIVER=array');
$_ENV['DB_CONNECTION'] = 'sqlite'; $_ENV['DB_DATABASE'] = ':memory:'; $_ENV['CACHE_STORE'] = 'array'; $_ENV['QUEUE_CONNECTION'] = 'sync';
$panel = $argv[1];
require $panel.'/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'ModernIndigo\\Shop\\')) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('ModernIndigo\\Shop\\'))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$app = require $panel.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.foreign_key_constraints' => false]);

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ModernIndigo\Shop\Models\{Invoice, Offer, Order, Payment, ResourceChange, Suspension};
use ModernIndigo\Shop\Services\{ResourceBillingService, ServerProvisioner, ShopService, ShopSettings, OfferGame};
use ModernIndigo\Shop\Services\Payments\{PaymentProvider, StripeProvider};
use Pterodactyl\Contracts\Servers\{CreatesServers, TogglesServerSuspension, UpdatesServerBuild};
use Pterodactyl\Models\{Server, User};

$fails = 0; $passes = 0;
function check(string $label, bool $ok): void { global $fails, $passes; if ($ok) { $passes++; } else { $fails++; echo "FAIL $label\n"; } }

// ---- the tables the shop touches ----
Schema::create('users', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('username'); $t->string('email'); $t->boolean('root_admin')->default(false); $t->string('password')->default(''); $t->string('language')->default('en'); $t->timestamps(); });
Schema::create('locations', function (Blueprint $t) { $t->increments('id'); $t->string('short'); $t->text('long')->nullable(); $t->timestamps(); });
Schema::create('eggs', function (Blueprint $t) { $t->increments('id'); $t->string('uuid')->nullable(); $t->string('name'); $t->text('startup')->nullable(); $t->json('docker_images')->nullable(); $t->json('features')->nullable(); $t->timestamps(); });
Schema::create('egg_variables', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('egg_id'); $t->string('name'); $t->text('description'); $t->string('env_variable'); $t->text('default_value'); $t->boolean('user_viewable')->default(true); $t->boolean('user_editable')->default(true); $t->text('rules')->nullable(); $t->timestamps(); });
Schema::create('servers', function (Blueprint $t) { $t->increments('id'); $t->string('uuid'); $t->string('uuidShort'); $t->unsignedInteger('node_id')->default(1); $t->string('name'); $t->unsignedInteger('owner_id'); $t->unsignedInteger('egg_id'); $t->unsignedInteger('allocation_id')->nullable(); $t->string('status')->nullable(); foreach (['memory', 'swap', 'disk', 'io', 'cpu', 'database_limit', 'allocation_limit', 'backup_limit'] as $c) { $t->integer($c)->nullable(); } $t->timestamps(); });
Schema::create('allocations', function (Blueprint $t) { $t->increments('id'); $t->unsignedInteger('node_id'); $t->string('ip')->default('127.0.0.1'); $t->integer('port')->default(25565); $t->unsignedInteger('server_id')->nullable(); $t->text('notes')->nullable(); $t->timestamps(); });
Schema::create('settings', function (Blueprint $t) { $t->increments('id'); $t->string('key')->unique(); $t->text('value'); });
Schema::create('extension_settings', function (Blueprint $t) { $t->increments('id'); $t->string('extension'); $t->string('key'); $t->string('scope')->default('global'); foreach (['user', 'server', 'node', 'egg', 'location', 'mount', 'database_host'] as $s) { $t->unsignedInteger($s.'_id')->nullable(); } $t->boolean('is_secret')->default(false); $t->text('value')->nullable(); $t->timestamps(); $t->unique(['extension', 'scope', 'key']); });
Schema::create('server_suspensions', function (Blueprint $t) { $t->unsignedInteger('server_id')->primary(); $t->string('reason'); $t->timestamps(); });
// A 1.x shop already in the database: one wallet and one reason, plus its settings.
Schema::create('shop_wallets', function (Blueprint $t) { $t->unsignedInteger('user_id')->primary(); $t->integer('balance_cents')->default(0); $t->timestamps(); });
DB::table('settings')->insert([
    ['key' => 'shop:enabled', 'value' => '1'], ['key' => 'shop:currency', 'value' => 'EUR'], ['key' => 'shop:min_topup', 'value' => '300'],
    ['key' => 'shop:stripe:enabled', 'value' => '1'], ['key' => 'shop:stripe:secret', 'value' => Illuminate\Support\Facades\Crypt::encryptString('sk_test_example')],
    ['key' => 'shop:res:enabled', 'value' => '1'], ['key' => 'shop:res:ram:price', 'value' => '200'], ['key' => 'shop:res:ram:max', 'value' => '8'],
    ['key' => 'shop:res:custom:enabled', 'value' => '1'], ['key' => 'shop:res:custom:eggs', 'value' => '1,2'],
]);
DB::table('servers')->insert(['id' => 900, 'uuid' => 'old', 'uuidShort' => 'old', 'name' => 'old', 'owner_id' => 1, 'egg_id' => 1, 'status' => 'suspended', 'memory' => 1024, 'disk' => 1024, 'cpu' => 100]);
DB::table('server_suspensions')->insert(['server_id' => 900, 'reason' => 'Shop: the time paid for has ended.']);

// ---- the migrations of the extension ----
foreach (glob(__DIR__.'/../database/migrations/*.php') as $file) { (require $file)->up(); }
check('tables made', Schema::hasTable('shop_offers') && Schema::hasTable('shop_suspensions') && Schema::hasColumn('shop_orders', 'base_resources'));
check('1.x reason carried over', Suspension::query()->find(900)?->reason === Suspension::EXPIRED);
$settings = app(ShopSettings::class);
check('settings imported: enabled', $settings->enabled() === true);
check('settings imported: min topup 3 EUR', $settings->minTopup() === 300);
check('settings imported: secret decrypted', $settings->get('stripe_secret') === 'sk_test_example');
check('settings imported: secret stored encrypted', DB::table('extension_settings')->where('key', 'stripe_secret')->value('is_secret') == 1);
check('settings imported: ram price', $settings->resourcePrice('ram') === 200 && $settings->resourceMax('ram') === 8);
check('settings imported: custom eggs', $settings->customEggIds() === [1, 2]);
(require glob(__DIR__.'/../database/migrations/*import_settings.php')[0])->up();
check('import runs twice safely', $settings->minTopup() === 300);

// ---- fakes for what talks to Wings ----
$app->instance(TogglesServerSuspension::class, new class implements TogglesServerSuspension {
    public function toggle(Server $server, string $action = self::ACTION_SUSPEND): void { Server::query()->whereKey($server->id)->update(['status' => $action === self::ACTION_SUSPEND ? 'suspended' : null]); }
});
$app->instance(CreatesServers::class, new class implements CreatesServers {
    public bool $fail = false; public array $last = [];
    public function create(array $input, ?Pterodactyl\Models\Objects\DeploymentObject $deployment = null): Server {
        if ($this->fail) { throw new RuntimeException('no room'); }
        $this->last = $input;
        $id = DB::table('servers')->insertGetId(['uuid' => uniqid(), 'uuidShort' => substr(uniqid(), -8), 'name' => $input['name'], 'owner_id' => $input['owner_id'], 'egg_id' => $input['egg_id'],
            'memory' => $input['memory'], 'disk' => $input['disk'], 'cpu' => $input['cpu'], 'database_limit' => $input['database_limit'], 'allocation_limit' => $input['allocation_limit'], 'backup_limit' => $input['backup_limit']]);
        return Server::query()->findOrFail($id);
    }
});
$app->instance(UpdatesServerBuild::class, new class implements UpdatesServerBuild {
    public function update(Server $server, array $input): Server { Server::query()->whereKey($server->id)->update(array_intersect_key($input, array_flip(['memory', 'disk', 'cpu', 'database_limit', 'backup_limit', 'allocation_limit']))); return $server->refresh(); }
});
$creator = app(CreatesServers::class);

DB::table('users')->insert([['id' => 1, 'username' => 'alex', 'email' => 'alex@monsite.fr'], ['id' => 2, 'username' => 'sam', 'email' => 'sam@monsite.fr']]);
DB::table('locations')->insert(['id' => 1, 'short' => 'fr1']);
DB::table('eggs')->insert([['id' => 1, 'name' => 'Paper', 'startup' => 'java', 'docker_images' => json_encode(['Java 21' => 'ghcr.io/java:21']), 'features' => json_encode(['eula'])], ['id' => 2, 'name' => 'FiveM', 'startup' => 'run', 'docker_images' => json_encode(['x' => 'img']), 'features' => null]]);
DB::table('egg_variables')->insert([['egg_id' => 2, 'name' => 'Licence', 'description' => '', 'env_variable' => 'FIVEM_LICENSE', 'default_value' => '', 'rules' => 'required|string'], ['egg_id' => 1, 'name' => 'Version', 'description' => '', 'env_variable' => 'VERSION', 'default_value' => 'latest', 'rules' => 'required|string']]);
$alex = User::query()->findOrFail(1); $sam = User::query()->findOrFail(2);

$shop = app(ShopService::class);
$billing = app(ResourceBillingService::class);

// ---- credit ----
$shop->move(1, 'adjust', 1500, 'gift');
check('credit added', $shop->balance(1) === 1500);
try { $shop->move(1, 'purchase', -2000); check('cannot go below zero', false); } catch (Pterodactyl\Exceptions\DisplayException) { check('cannot go below zero', $shop->balance(1) === 1500); }

// ---- buying ----
$offer = Offer::query()->create(['name' => 'Paper Standard', 'price_cents' => 999, 'duration_days' => 30, 'egg_id' => 1, 'location_id' => 1, 'memory' => 4096, 'disk' => 20480, 'cpu' => 150, 'database_limit' => 1, 'allocation_limit' => 0, 'backup_limit' => 2, 'stock' => 2, 'enabled' => true]);
$order = $shop->purchase($alex, $offer);
check('order active', $order->status === Order::ACTIVE && $order->server_id !== null);
check('credit taken', $shop->balance(1) === 501);
check('stock down', $offer->refresh()->stock === 1);
check('expires in 30 days', abs($order->expires_at->diffInDays(now()->addDays(30))) < 1);
check('egg defaults passed', ($creator->last['environment']['VERSION'] ?? null) === 'latest' && $creator->last['image'] === 'ghcr.io/java:21');
check('baseline kept', $order->base_resources['memory'] === 4096);

$creator->fail = true;
$shop->move(1, 'adjust', 1000, 'more');
try { $shop->purchase($alex, $offer); check('failed purchase throws', false); } catch (Pterodactyl\Exceptions\DisplayException) { check('failed purchase throws', true); }
check('failed purchase paid back', $shop->balance(1) === 1501 && $offer->refresh()->stock === 1);
check('failed order recorded', Order::query()->where('status', Order::FAILED)->count() === 1);
$creator->fail = false;

// ---- expiry and renewal ----
Order::query()->whereKey($order->id)->update(['expires_at' => now()->subMinute()]);
check('expire suspends', $shop->expireDue() === 1);
$server = Server::query()->find($order->server_id);
check('server suspended with reason', $server->isSuspended() && Suspension::query()->find($server->id)?->reason === Suspension::EXPIRED);
check('order expired', $order->refresh()->status === Order::EXPIRED);
$shop->renew($alex, $order);
check('renew gives server back', ! Server::query()->find($order->server_id)->isSuspended());
check('renew charged', $shop->balance(1) === 502);
check('renew from now', $order->refresh()->status === Order::ACTIVE && $order->expires_at->isFuture());
try { $shop->renew($sam, $order); check('cannot renew others', false); } catch (Pterodactyl\Exceptions\DisplayException) { check('cannot renew others', true); }

// An admin suspension is not lifted by a renewal.
Server::query()->whereKey($order->server_id)->update(['status' => 'suspended']);
Suspension::query()->whereKey($order->server_id)->delete();
$shop->move(1, 'adjust', 999, 'x');
$shop->renew($alex, $order);
check('admin suspension kept', Server::query()->find($order->server_id)->isSuspended());
Server::query()->whereKey($order->server_id)->update(['status' => null]);

// ---- payments ----
$fake = new class implements PaymentProvider {
    public string $answer = self::PENDING;
    public function code(): string { return 'stripe'; }
    public function label(): string { return 'Stripe'; }
    public function configured(): bool { return true; }
    public function createCheckout(Payment $payment, string $successUrl, string $cancelUrl, string $description): array { return ['ref' => 'cs_1', 'url' => 'https://checkout.example/'.$payment->token]; }
    public function status(Payment $payment): string { return $this->answer; }
};
$shop->providerOverrides = ['stripe' => $fake];
try { $shop->startPayment($sam, 'stripe', 100); check('topup below min refused', false); } catch (Pterodactyl\Exceptions\DisplayException) { check('topup below min refused', true); }
$payment = $shop->startPayment($sam, 'stripe', 0, $offer);
check('only the missing amount', $payment->amount_cents === 999 && str_contains((string) $payment->checkout_url, $payment->token));
check('pending stays pending', $shop->settle($payment) === PaymentProvider::PENDING && $shop->balance(2) === 0);
$fake->answer = PaymentProvider::PAID;
check('paid settles', $shop->settle($payment) === PaymentProvider::PAID);
check('intent ran: offer bought', Order::query()->where('user_id', 2)->where('status', Order::ACTIVE)->count() === 1 && $shop->balance(2) === 0);
check('settle twice adds nothing', $shop->settle($payment->refresh()) === PaymentProvider::PAID && $shop->balance(2) === 0 && DB::table('shop_transactions')->where('payment_id', $payment->id)->count() === 1);
check('stock sold out', ! $offer->refresh()->isAvailable());

// ---- stripe signature ----
$stripe = app(StripeProvider::class);
$body = '{"type":"checkout.session.completed"}'; $ts = time();
$sig = 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$body, 'whsec_x');
check('stripe signature ok', $stripe->signatureIsValid($body, $sig, 'whsec_x'));
check('stripe signature wrong secret', ! $stripe->signatureIsValid($body, $sig, 'whsec_y'));
check('stripe signature too old', ! $stripe->signatureIsValid($body, $sig, 'whsec_x', $ts + 301));

// ---- resources ----
Carbon::setTestNow(Carbon::create(2027, 1, 16, 12)); // 16 days left of 31
$limits = $billing->limits($order->refresh());
check('ram limits', $limits['ram']['min'] === 4 && $limits['ram']['max'] === 12 && $limits['ram']['current'] === 4);
check('unpriced resources hidden', ! isset($limits['disk']));
$billing->adjust($alex, $order, ['ram' => 6]);
check('server raised', Server::query()->find($order->server_id)->memory === 6144);
check('monthly cost', $order->refresh()->resource_cents === 400);
check('prorated change', ResourceChange::query()->where('order_id', $order->id)->value('amount_cents') === (int) round(400 * 16 / 31));
try { $billing->adjust($alex, $order, ['ram' => 3]); check('below the offer refused', false); } catch (Pterodactyl\Exceptions\DisplayException) { check('below the offer refused', true); }

// ---- invoices ----
Carbon::setTestNow(Carbon::create(2027, 2, 1, 8));
$before = $shop->balance(1);
check('one invoice', $billing->buildInvoices() === 1);
check('no second invoice', $billing->buildInvoices() === 0);
$invoice = Invoice::query()->where('user_id', 1)->first();
check('invoice total', $invoice->total_cents === 400 + (int) round(400 * 16 / 31));
check('paid from credit when enough', $before >= $invoice->total_cents ? $invoice->status === Invoice::PAID : $invoice->status === Invoice::OPEN);
if ($invoice->status === Invoice::OPEN) {
    Carbon::setTestNow(Carbon::create(2027, 2, 9));
    check('overdue suspends', $billing->suspendOverdue() >= 1 && Server::query()->find($order->server_id)->isSuspended());
    $shop->move(1, 'adjust', 5000, 'pay');
    $billing->pay($alex, $invoice);
    check('paying gives back', ! Server::query()->find($order->server_id)->isSuspended());
}

// ---- custom servers ----
Carbon::setTestNow(Carbon::create(2027, 3, 1, 9));
$settings->set('res_ram_cmin', 2); $settings->set('res_ram_cmax', 16);
$shop->move(2, 'adjust', 2000, 'x');
try { $billing->createCustom($sam, 2, null, ['ram' => 4], 'Ma ville'); check('missing variable refused', false); } catch (Pterodactyl\Exceptions\DisplayException) { check('missing variable refused', true); }
$custom = $billing->createCustom($sam, 2, null, ['ram' => 4], 'Ma ville', ['FIVEM_LICENSE' => 'cfx_x']);
check('custom made', $custom->status === Order::ACTIVE && $custom->isCustom() && $custom->resource_cents === 800);
check('custom first month charged', $shop->balance(2) === 1200);
check('custom variable passed', $creator->last['environment']['FIVEM_LICENSE'] === 'cfx_x');
try { $shop->renew($sam, $custom); check('custom has no renewal', false); } catch (Pterodactyl\Exceptions\DisplayException) { check('custom has no renewal', true); }

// ---- cancel and refund ----
$shop->cancel($alex, $order);
check('cancel suspends', Server::query()->find($order->server_id)->isSuspended() && $order->refresh()->status === Order::CANCELLED && $order->resource_cents === 0);
$was = $shop->balance(1);
$shop->adminRefund($order, 500);
check('refund credited', $shop->balance(1) === $was + 500);
$shop->adminRenew($order);
check('admin renew gives back', ! Server::query()->find($order->server_id)->isSuspended() && $order->refresh()->status === Order::ACTIVE);

// ---- generator ----
check('kind from features', OfferGame::of(Pterodactyl\Models\Egg::query()->find(1)) === 'minecraft' && OfferGame::of(Pterodactyl\Models\Egg::query()->find(2)) === 'fivem');
check('price ends in .99', OfferGame::price(4096, 200, 299) === 799);

echo "\n$passes passed, $fails failed\n";
exit($fails > 0 ? 1 : 0);
