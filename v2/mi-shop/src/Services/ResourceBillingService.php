<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use ModernIndigo\Shop\Models\Invoice;
use ModernIndigo\Shop\Models\InvoiceLine;
use ModernIndigo\Shop\Models\Order;
use ModernIndigo\Shop\Models\ResourceChange;
use ModernIndigo\Shop\Models\Suspension;
use Pterodactyl\Contracts\Servers\UpdatesServerBuild;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * Lets a client raise or lower the resources of a server bought in the shop, and bills the difference monthly, at the
 * price set per component. A change made during a month is charged for the part of the month left; on the first of
 * each month an invoice gathers the recurring cost and those changes, and is paid from the credit.
 */
class ResourceBillingService
{
    private const array FIELDS = ['memory', 'disk', 'cpu', 'database_limit', 'backup_limit', 'allocation_limit'];

    public function __construct(
        private readonly ShopSettings $settings,
        private readonly ShopService $shop,
        private readonly UpdatesServerBuild $builder,
        private readonly Suspensions $suspensions,
        private readonly ServerProvisioner $provisioner,
    ) {}

    /** @return array<string, int> the resources for sale (a price was set), key => price in cents */
    public function prices(): array
    {
        $prices = [];
        foreach (array_keys(ShopSettings::RESOURCES) as $key) {
            $price = $this->settings->resourcePrice($key);
            if ($price > 0) {
                $prices[$key] = $price;
            }
        }

        return $prices;
    }

    /**
     * The resources of a server as whole units (GB of RAM, hundreds of percent of CPU, number of databases...).
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, int>
     */
    public function toUnits(array $fields): array
    {
        $units = [];
        foreach (ShopSettings::RESOURCES as $key => $meta) {
            $units[$key] = intdiv((int) ($fields[$meta['field']] ?? 0), $meta['unit']);
        }

        return $units;
    }

    /** @return array<string, int> the server fields of the baseline: the floor, and where the extra is counted from */
    public function baseline(Order $order): array
    {
        $fields = array_fill_keys(self::FIELDS, 0);

        if (is_array($order->base_resources)) {
            return array_merge($fields, array_map(intval(...), array_intersect_key($order->base_resources, $fields)));
        }
        if ($order->offer !== null) {
            foreach (self::FIELDS as $field) {
                $fields[$field] = (int) $order->offer->{$field};
            }

            return $fields;
        }
        if ($order->server !== null) {
            foreach (self::FIELDS as $field) {
                $fields[$field] = (int) ($order->server->{$field} ?? 0);
            }
        }

        return $fields;
    }

    /** @return array<string, int> */
    private function serverUnits(Order $order): array
    {
        return $order->server !== null
            ? $this->toUnits($order->server->only(self::FIELDS))
            : $this->toUnits($this->baseline($order));
    }

    /**
     * What a client may set for each resource of an order, in whole units.
     *
     * @return array<string, array{min: int, max: int, current: int, price: int, billedFrom: int}>
     */
    public function limits(Order $order): array
    {
        $custom = $order->isCustom();
        $base = $this->toUnits($this->baseline($order));
        $current = $this->serverUnits($order);

        $out = [];
        foreach ($this->prices() as $key => $price) {
            $min = $custom ? $this->settings->customMin($key) : $base[$key];
            $max = max($min, $custom ? $this->settings->customMax($key) : $base[$key] + $this->settings->resourceMax($key));
            $out[$key] = [
                'min' => $min,
                'max' => $max,
                'current' => min(max($min, $current[$key] ?? $min), $max),
                'price' => $price,
                'billedFrom' => $base[$key],
            ];
        }

        return $out;
    }

    /**
     * What the client sees to build a custom server.
     *
     * @return array{enabled: bool, eggs: list<array{id: int, name: string, variables: list<array{env: string, name: string, description: string}>}>, locations: list<array{id: int, name: string}>, items: list<array{key: string, unit: int, min: int, max: int, default: int, price: int}>, max_per_user: int, owned: int}
     */
    public function customConfig(User $user): array
    {
        if (! $this->settings->customEnabled()) {
            return ['enabled' => false, 'eggs' => [], 'locations' => [], 'items' => [], 'max_per_user' => 0, 'owned' => 0];
        }

        $eggs = Egg::query()->whereIn('id', $this->settings->customEggIds() ?: [0])->with('variables')->orderBy('name')->get()
            ->map(fn (Egg $egg): array => ['id' => $egg->id, 'name' => $egg->name, 'variables' => EggVariables::required($egg)])
            ->values()->all();

        $locationIds = $this->settings->customLocationIds();
        $locations = $locationIds === [] ? [] : Location::query()->whereIn('id', $locationIds)->orderBy('short')->get(['id', 'short'])
            ->map(fn (Location $location): array => ['id' => $location->id, 'name' => (string) $location->short])->values()->all();

        $items = [];
        foreach ($this->prices() as $key => $price) {
            $min = $this->settings->customMin($key);
            $max = $this->settings->customMax($key);
            if ($max <= 0 || $max <= $min) {
                continue;
            }
            $items[] = ['key' => $key, 'unit' => ShopSettings::RESOURCES[$key]['unit'], 'min' => $min, 'max' => $max, 'default' => $min, 'price' => $price];
        }

        return [
            'enabled' => $eggs !== [] && $items !== [],
            'eggs' => $eggs,
            'locations' => $locations,
            'items' => $items,
            'max_per_user' => $this->settings->customMaxPerUser(),
            'owned' => $this->countCustom($user),
        ];
    }

    public function countCustom(User $user): int
    {
        return Order::query()->where('user_id', $user->id)->whereNull('offer_id')->where('status', Order::ACTIVE)->count();
    }

    /**
     * The monthly cost, in cents, of the resources of an order above its baseline.
     *
     * @param  array<string, int>|null  $units  the chosen units per resource; the server's own when left out
     */
    public function monthlyCost(Order $order, ?array $units = null): int
    {
        $base = $this->toUnits($this->baseline($order));
        $units ??= $this->serverUnits($order);

        $total = 0;
        foreach ($this->prices() as $key => $price) {
            $total += max(0, ($units[$key] ?? 0) - $base[$key]) * $price;
        }

        return $total;
    }

    /**
     * Applies the resources a client chose to their server, and records the part of the month left to pay.
     *
     * @param  array<string, int>  $chosen
     *
     * @throws DisplayException
     */
    public function adjust(User $user, Order $order, array $chosen, ?CarbonInterface $now = null): Order
    {
        if (! $this->settings->resourceBillingEnabled() && ! $this->settings->customEnabled()) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.resources_off'));
        }
        if ($order->user_id !== $user->id) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.not_yours'));
        }
        $server = $order->server_id === null ? null : Server::query()->find($order->server_id);
        if ($order->status !== Order::ACTIVE || ! $server instanceof Server) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.resources_locked'));
        }

        $limits = $this->limits($order);
        $base = $this->baseline($order);
        $fields = $server->only(self::FIELDS);
        $units = [];
        foreach ($limits as $key => $range) {
            $want = (int) ($chosen[$key] ?? $range['current']);
            if ($want < $range['min'] || $want > $range['max']) {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.out_of_range', ['resource' => $key]));
            }
            $units[$key] = $want;
            $fields[ShopSettings::RESOURCES[$key]['field']] = $want * ShopSettings::RESOURCES[$key]['unit'];
        }

        $oldMonthly = $order->resource_cents;
        $newMonthly = $this->monthlyCost($order, $units);
        if ($newMonthly === $oldMonthly && $fields == $server->only(self::FIELDS)) {
            return $order;
        }

        try {
            $this->builder->update($server, $fields);
        } catch (Throwable $exception) {
            report($exception);

            throw new DisplayException(trans('ext-mi-shop::messages.errors.change_failed'));
        }

        $now = $now !== null ? Carbon::instance($now) : Carbon::now();
        $amount = $this->prorate($newMonthly - $oldMonthly, $now);

        DB::transaction(function () use ($order, $newMonthly, $base, $user, $amount, $now): void {
            $order->base_resources = $order->base_resources ?: $base;
            $order->resource_cents = $newMonthly;
            $order->save();

            if ($amount !== 0) {
                ResourceChange::query()->create([
                    'user_id' => $user->id,
                    'order_id' => $order->id,
                    'description' => $order->offer_name.' ('.$now->format('d/m').')',
                    'amount_cents' => $amount,
                ]);
            }
        });

        return $order->refresh();
    }

    /**
     * Builds a server the client configured themselves. The rest of the current month is taken from the credit now,
     * then it is billed every month like any other resources; nothing is free.
     *
     * @param  array<string, int>  $chosen
     * @param  array<string, mixed>  $variables
     *
     * @throws DisplayException
     */
    public function createCustom(User $user, int $eggId, ?int $locationId, array $chosen, string $name, array $variables = [], ?CarbonInterface $now = null): Order
    {
        if (! $this->settings->customEnabled()) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.custom_off'));
        }
        $name = mb_trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.name_required'));
        }
        if (! in_array($eggId, $this->settings->customEggIds(), true)) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.game_unavailable'));
        }

        $egg = Egg::query()->with('variables')->findOrFail($eggId);
        $environment = [];
        foreach (EggVariables::required($egg) as $variable) {
            $value = mb_trim((string) ($variables[$variable['env']] ?? ''));
            if ($value === '') {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.fill_variable', ['name' => $variable['name']]));
            }
            $environment[$variable['env']] = $value;
        }

        $allowed = $this->settings->customLocationIds();
        if ($allowed !== []) {
            if ($locationId === null || ! in_array($locationId, $allowed, true)) {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.choose_location'));
            }
            $locations = [$locationId];
        } else {
            $locations = array_map(intval(...), Location::query()->pluck('id')->all());
        }

        $max = $this->settings->customMaxPerUser();
        if ($max > 0 && $this->countCustom($user) >= $max) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.custom_limit', ['max' => $max]));
        }

        $fields = array_fill_keys(self::FIELDS, 0);
        $monthly = 0;
        foreach ($this->prices() as $key => $price) {
            $units = (int) ($chosen[$key] ?? $this->settings->customMin($key));
            if ($units < $this->settings->customMin($key) || $units > $this->settings->customMax($key)) {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.out_of_range', ['resource' => $key]));
            }
            $fields[ShopSettings::RESOURCES[$key]['field']] = $units * ShopSettings::RESOURCES[$key]['unit'];
            $monthly += $units * $price;
        }
        if ($monthly <= 0) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.choose_resources'));
        }

        $now = $now !== null ? Carbon::instance($now) : Carbon::now();
        $firstCharge = max(0, $this->prorate($monthly, $now));
        if ($this->shop->balance($user->id) < $firstCharge) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.custom_credit', ['amount' => $this->shop->format($firstCharge)]));
        }

        $order = DB::transaction(function () use ($user, $name, $monthly, $firstCharge, $now): Order {
            $order = Order::query()->create([
                'user_id' => $user->id,
                'offer_id' => null,
                'offer_name' => $name,
                'status' => Order::PROVISIONING,
                'price_cents' => 0,
                'duration_days' => 30,
                'resource_cents' => $monthly,
                'base_resources' => array_fill_keys(self::FIELDS, 0),
            ]);
            if ($firstCharge > 0) {
                $this->shop->move($user->id, 'custom', -$firstCharge, $name.' ('.$now->format('d/m').')', ['order_id' => $order->id]);
            }

            return $order;
        });

        try {
            /** @var array{memory: int, disk: int, cpu: int, database_limit: int, allocation_limit: int, backup_limit: int} $fields */
            $server = $this->provisioner->provisionCustom($user, $eggId, $fields, $name, $locations, $environment);
        } catch (Throwable $exception) {
            report($exception);
            DB::transaction(function () use ($order, $firstCharge): void {
                if ($firstCharge > 0) {
                    $this->shop->move($order->user_id, 'refund', $firstCharge, $order->offer_name.' (not delivered)', ['order_id' => $order->id]);
                }
                $order->update(['status' => Order::FAILED]);
            });

            throw new DisplayException($user->root_admin
                ? trans('ext-mi-shop::messages.errors.not_made_admin', ['reason' => $exception->getMessage()])
                : trans('ext-mi-shop::messages.errors.not_made'));
        }

        $order->update(['server_id' => $server->id, 'status' => Order::ACTIVE]);

        return $order->refresh();
    }

    /** The part of a monthly amount that is left to pay from a day until the end of its month (today counts). */
    public function prorate(int $monthlyDelta, CarbonInterface $day): int
    {
        if ($monthlyDelta === 0) {
            return 0;
        }
        $daysInMonth = $day->daysInMonth;

        return (int) round($monthlyDelta * ($daysInMonth - $day->day + 1) / $daysInMonth);
    }

    /**
     * Makes the invoices of a month: the recurring cost of every server's resources plus the changes waiting. Paid from
     * the credit straight away when there is enough. Safe to run more than once.
     *
     * @return int how many invoices were made
     */
    public function buildInvoices(?CarbonInterface $onDate = null): int
    {
        $onDate = $onDate !== null ? Carbon::instance($onDate) : Carbon::now();
        $period = $onDate->format('Y-m');
        $made = 0;

        $userIds = Order::query()->where('status', Order::ACTIVE)->where('resource_cents', '>', 0)->distinct()->pluck('user_id')
            ->merge(ResourceChange::query()->whereNull('invoice_id')->distinct()->pluck('user_id'))
            ->unique();

        foreach ($userIds as $userId) {
            $userId = (int) $userId;
            if (Invoice::query()->where('user_id', $userId)->where('period', $period)->exists()) {
                continue;
            }
            $lines = [];
            foreach (Order::query()->where('user_id', $userId)->where('status', Order::ACTIVE)->where('resource_cents', '>', 0)->get() as $order) {
                $lines[] = ['order_id' => $order->id, 'label' => $order->offer_name.' ('.$period.')', 'amount_cents' => $order->resource_cents];
            }
            $changes = ResourceChange::query()->where('user_id', $userId)->whereNull('invoice_id')->get();
            foreach ($changes as $change) {
                $lines[] = ['order_id' => $change->order_id, 'label' => $change->description, 'amount_cents' => $change->amount_cents];
            }
            if ($lines === []) {
                continue;
            }
            $total = max(0, array_sum(array_column($lines, 'amount_cents')));

            $invoice = DB::transaction(function () use ($userId, $period, $lines, $total, $onDate, $changes): Invoice {
                $invoice = Invoice::query()->create([
                    'user_id' => $userId,
                    'period' => $period,
                    'status' => Invoice::OPEN,
                    'total_cents' => $total,
                    'due_at' => $onDate->copy()->addDays($this->settings->invoiceDueDays()),
                ]);
                foreach ($lines as $line) {
                    InvoiceLine::query()->create($line + ['invoice_id' => $invoice->id]);
                }
                foreach ($changes as $change) {
                    $change->update(['invoice_id' => $invoice->id]);
                }

                return $invoice;
            });
            $made++;

            try {
                $user = User::query()->find($userId);
                if ($user instanceof User && $this->shop->balance($userId) >= $total) {
                    $this->pay($user, $invoice);
                }
            } catch (Throwable $exception) {
                Log::warning('An invoice could not be paid automatically.', ['invoice' => $invoice->id, 'error' => $exception->getMessage()]);
            }
        }

        return $made;
    }

    /**
     * Pays an invoice from the credit, and gives back the servers suspended for an unpaid invoice.
     *
     * @throws DisplayException
     */
    public function pay(User $user, Invoice $invoice): Invoice
    {
        if ($invoice->user_id !== $user->id) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.not_yours'));
        }
        if ($invoice->status !== Invoice::OPEN) {
            return $invoice;
        }
        if ($invoice->total_cents > 0) {
            if ($this->shop->balance($user->id) < $invoice->total_cents) {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.not_enough_credit'));
            }
            $this->shop->move($user->id, 'invoice', -$invoice->total_cents, 'Invoice '.$invoice->period);
        }
        $invoice->update(['status' => Invoice::PAID, 'paid_at' => now()]);

        $stillOverdue = Invoice::query()->where('user_id', $user->id)->where('status', Invoice::OPEN)
            ->whereNotNull('due_at')->where('due_at', '<', now())->exists();
        if (! $stillOverdue) {
            foreach (Order::query()->where('user_id', $user->id)->where('status', Order::ACTIVE)->whereNotNull('server_id')->pluck('server_id') as $serverId) {
                $this->suspensions->lift((int) $serverId, [Suspension::UNPAID]);
            }
        }

        return $invoice->refresh();
    }

    /** @return int how many servers were suspended for an invoice past its due date */
    public function suspendOverdue(?CarbonInterface $now = null): int
    {
        $count = 0;
        $userIds = Invoice::query()->where('status', Invoice::OPEN)->whereNotNull('due_at')
            ->where('due_at', '<', $now ?? Carbon::now())->distinct()->pluck('user_id');

        foreach ($userIds as $userId) {
            foreach (Order::query()->where('user_id', $userId)->where('status', Order::ACTIVE)->whereNotNull('server_id')->pluck('server_id') as $serverId) {
                if ($this->suspensions->suspend((int) $serverId, Suspension::UNPAID)) {
                    $count++;
                }
            }
        }

        return $count;
    }
}
