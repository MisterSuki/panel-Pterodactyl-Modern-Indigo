<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ModernIndigo\Shop\Models\Category;
use ModernIndigo\Shop\Models\Invoice;
use ModernIndigo\Shop\Models\Offer;
use ModernIndigo\Shop\Models\Order;
use ModernIndigo\Shop\Models\Transaction;
use ModernIndigo\Shop\Services\OfferGame;
use ModernIndigo\Shop\Services\Payments\PaymentProvider;
use ModernIndigo\Shop\Services\ResourceBillingService;
use ModernIndigo\Shop\Services\ShopService;
use ModernIndigo\Shop\Services\ShopSettings;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The shop, seen by the people who buy. Every price and every amount is decided here, from what the panel has; what the
 * browser sends is only which offer, which order and which way to pay.
 */
class ClientShopController
{
    public function __construct(
        private readonly ShopService $shop,
        private readonly ShopSettings $settings,
        private readonly ResourceBillingService $billing,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->settings->enabled()) {
            return new JsonResponse(['enabled' => false]);
        }
        $user = $this->user($request);

        return new JsonResponse([
            'enabled' => true,
            'currency' => $this->settings->currency(),
            'balance_cents' => $this->shop->balance($user->id),
            'min_topup_cents' => $this->settings->minTopup(),
            'max_topup_cents' => $this->settings->maxTopup(),
            'providers' => array_values(array_map(fn (PaymentProvider $provider): array => ['code' => $provider->code(), 'label' => $provider->label()], $this->shop->availableProviders())),
            'custom' => $this->billing->customConfig($user),
            'categories' => Category::query()
                ->whereIn('id', Offer::query()->where('enabled', true)->whereNotNull('category_id')->select('category_id'))
                ->orderBy('position')->orderBy('name')->get(['id', 'name'])
                ->map(fn (Category $category): array => ['id' => $category->id, 'name' => $category->name])->all(),
            'offers' => Offer::query()->with(['location:id,short', 'egg.tags'])->where('enabled', true)->orderBy('position')->orderBy('price_cents')->get()
                ->map(fn (Offer $offer): array => [
                    'id' => $offer->id,
                    'category_id' => $offer->category_id,
                    'name' => $offer->name,
                    'description' => $offer->description,
                    'price_cents' => $offer->price_cents,
                    'duration_days' => $offer->duration_days,
                    'memory' => $offer->memory,
                    'disk' => $offer->disk,
                    'cpu' => $offer->cpu,
                    'databases' => $offer->database_limit,
                    'backups' => $offer->backup_limit,
                    'location' => $offer->location?->short,
                    'available' => $offer->isAvailable(),
                    'stock' => $offer->stock,
                    'game' => OfferGame::of($offer->egg),
                    'featured' => $offer->featured,
                ])->all(),
            'orders' => Order::query()->with('server:id,uuidShort,name')->where('user_id', $user->id)->where('status', '!=', Order::FAILED)
                ->orderByDesc('id')->limit(50)->get()
                ->map(fn (Order $order): array => [
                    'id' => $order->id,
                    'name' => $order->offer_name,
                    'status' => $order->status,
                    'price_cents' => $order->price_cents,
                    'duration_days' => $order->duration_days,
                    'expires_at' => $order->expires_at?->toAtomString(),
                    'custom' => $order->isCustom(),
                    'monthly_cents' => $order->resource_cents,
                    'server' => $order->server !== null ? ['identifier' => $order->server->uuidShort, 'name' => $order->server->name] : null,
                ])->all(),
            'invoices' => Invoice::query()->where('user_id', $user->id)->orderByDesc('id')->limit(12)->get()
                ->map(fn (Invoice $invoice): array => [
                    'id' => $invoice->id,
                    'period' => $invoice->period,
                    'status' => $invoice->status,
                    'total_cents' => $invoice->total_cents,
                    'due_at' => $invoice->due_at?->toAtomString(),
                    'overdue' => $invoice->isOverdue(),
                ])->all(),
            'transactions' => Transaction::query()->where('user_id', $user->id)->orderByDesc('id')->limit(30)->get()
                ->map(fn (Transaction $transaction): array => [
                    'id' => $transaction->id,
                    'type' => $transaction->type,
                    'amount_cents' => $transaction->amount_cents,
                    'note' => $transaction->note,
                    'at' => $transaction->created_at?->toAtomString(),
                ])->all(),
        ]);
    }

    public function buy(Request $request): JsonResponse
    {
        $request->validate(['offer_id' => ['required', 'integer']]);
        $user = $this->user($request);
        $order = $this->shop->purchase($user, Offer::query()->findOrFail($request->integer('offer_id')));

        return new JsonResponse(['order_id' => $order->id, 'balance_cents' => $this->shop->balance($user->id)], 201);
    }

    public function renew(Request $request): JsonResponse
    {
        $request->validate(['order_id' => ['required', 'integer']]);
        $user = $this->user($request);
        $this->shop->renew($user, $this->order($user, $request->integer('order_id')));

        return new JsonResponse(['balance_cents' => $this->shop->balance($user->id)]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $request->validate(['order_id' => ['required', 'integer']]);
        $user = $this->user($request);
        $this->shop->cancel($user, $this->order($user, $request->integer('order_id')));

        return new JsonResponse(['ok' => true]);
    }

    public function payInvoice(Request $request, int $invoice): JsonResponse
    {
        $user = $this->user($request);
        $model = Invoice::query()->where('user_id', $user->id)->findOrFail($invoice);
        $this->billing->pay($user, $model);

        return new JsonResponse(['balance_cents' => $this->shop->balance($user->id)]);
    }

    /**
     * Opens a payment at a provider: to add credit, or to pay for an offer or a renewal that the credit does not cover
     * (only what is missing is asked). Gives where to send the person.
     */
    public function topup(Request $request): JsonResponse
    {
        $request->validate([
            'provider' => ['required', 'string', 'in:'.implode(',', ShopSettings::PROVIDERS)],
            'amount_cents' => ['nullable', 'integer'],
            'offer_id' => ['nullable', 'integer'],
            'order_id' => ['nullable', 'integer'],
        ]);
        $user = $this->user($request);
        $offer = $request->filled('offer_id') ? Offer::query()->findOrFail($request->integer('offer_id')) : null;
        $order = $request->filled('order_id') ? $this->order($user, $request->integer('order_id')) : null;
        $payment = $this->shop->startPayment($user, $request->string('provider')->toString(), $request->integer('amount_cents'), $offer, $order);

        return new JsonResponse(['url' => $payment->checkout_url], 201);
    }

    /** The servers of the person bought in the shop, for the dashboard and the "Resources" page of a server. */
    public function servers(Request $request): JsonResponse
    {
        $changeable = $this->settings->resourceBillingEnabled() || $this->settings->customEnabled();
        $servers = Order::query()->where('user_id', $this->user($request)->id)
            ->whereIn('status', [Order::ACTIVE, Order::EXPIRED])->whereNotNull('server_id')
            ->with('server:id,uuid,uuidShort')->get()
            ->filter(fn (Order $order): bool => $order->server !== null)
            ->map(fn (Order $order): array => [
                'uuid' => $order->server?->uuid,
                'identifier' => $order->server?->uuidShort,
                'status' => $order->status,
                'custom' => $order->isCustom(),
                'changeable' => $changeable && $order->status === Order::ACTIVE,
                'expires_at' => $order->expires_at?->toAtomString(),
            ])->values();

        return new JsonResponse(['servers' => $servers]);
    }

    public function resources(Request $request, Server $server): JsonResponse
    {
        $order = $this->orderForServer($request, $server);
        $items = [];
        foreach ($this->billing->limits($order) as $key => $range) {
            $items[] = [
                'key' => $key,
                'unit' => ShopSettings::RESOURCES[$key]['unit'],
                'min' => $range['min'],
                'max' => $range['max'],
                'current' => $range['current'],
                'price_cents' => $range['price'],
                'billed_from' => $range['billedFrom'],
            ];
        }

        return new JsonResponse([
            'currency' => $this->settings->currency(),
            'balance_cents' => $this->shop->balance($order->user_id),
            'monthly_cents' => $order->resource_cents,
            'custom' => $order->isCustom(),
            'items' => $items,
        ]);
    }

    public function updateResources(Request $request, Server $server): JsonResponse
    {
        $order = $this->orderForServer($request, $server);
        $request->validate(['resources' => ['required', 'array'], 'resources.*' => ['integer', 'min:0']]);
        $chosen = [];
        foreach (array_keys(ShopSettings::RESOURCES) as $key) {
            if ($request->has('resources.'.$key)) {
                $chosen[$key] = $request->integer('resources.'.$key);
            }
        }
        $order = $this->billing->adjust($this->user($request), $order, $chosen);

        return new JsonResponse(['monthly_cents' => $order->resource_cents, 'balance_cents' => $this->shop->balance($order->user_id)]);
    }

    public function createCustom(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'egg_id' => ['required', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'resources' => ['required', 'array'],
            'resources.*' => ['integer', 'min:0'],
            'variables' => ['nullable', 'array'],
            'variables.*' => ['nullable', 'string', 'max:1000'],
        ]);
        $chosen = [];
        foreach (array_keys(ShopSettings::RESOURCES) as $key) {
            if ($request->has('resources.'.$key)) {
                $chosen[$key] = $request->integer('resources.'.$key);
            }
        }
        $user = $this->user($request);
        $order = $this->billing->createCustom(
            $user,
            $request->integer('egg_id'),
            $request->filled('location_id') ? $request->integer('location_id') : null,
            $chosen,
            $request->string('name')->toString(),
            (array) $request->input('variables', []),
        );

        return new JsonResponse(['order_id' => $order->id, 'balance_cents' => $this->shop->balance($user->id)], 201);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function order(User $user, int $id): Order
    {
        $order = Order::query()->where('user_id', $user->id)->find($id);
        if (! $order instanceof Order) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.not_yours'));
        }

        return $order;
    }

    /** @throws DisplayException */
    private function orderForServer(Request $request, Server $server): Order
    {
        if (! $this->settings->resourceBillingEnabled() && ! $this->settings->customEnabled()) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.resources_off'));
        }
        $order = Order::query()->where('user_id', $this->user($request)->id)->where('server_id', $server->id)
            ->where('status', Order::ACTIVE)->first();
        if (! $order instanceof Order) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.not_shop_server'));
        }

        return $order;
    }
}
