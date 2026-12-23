<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ModernIndigo\Shop\Models\Category;
use ModernIndigo\Shop\Models\Offer;
use ModernIndigo\Shop\Models\Order;
use ModernIndigo\Shop\Models\Payment;
use ModernIndigo\Shop\Models\Transaction;
use ModernIndigo\Shop\Services\EggVariables;
use ModernIndigo\Shop\Services\OfferGame;
use ModernIndigo\Shop\Services\ShopService;
use ModernIndigo\Shop\Services\ShopSettings;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * The shop, seen by the administration (root administrators only, as every admin API route of an extension): the
 * offers and their categories, the generator, the orders, the credit and the payments, and the prices of the resources.
 * The general settings and the keys of the payment providers are on the settings form of the extension.
 */
class AdminShopController
{
    public function __construct(private readonly ShopService $shop, private readonly ShopSettings $settings) {}

    /** What the pages need to fill their lists: eggs, locations, categories and the currency. */
    public function lookups(): JsonResponse
    {
        $required = EggVariables::requiredByEgg();

        return new JsonResponse([
            'currency' => $this->settings->currency(),
            'eggs' => Egg::query()->with('tags')->orderBy('name')->get()->map(fn (Egg $egg): array => [
                'id' => $egg->id,
                'name' => $egg->name,
                'kind' => OfferGame::of($egg),
                'required' => $required[$egg->id] ?? [],
                'offers' => Offer::query()->where('egg_id', $egg->id)->count(),
            ])->all(),
            'locations' => Location::query()->orderBy('short')->get(['id', 'short', 'long'])
                ->map(fn (Location $location): array => ['id' => $location->id, 'name' => (string) $location->short, 'description' => $location->long])->all(),
            'categories' => Category::query()->withCount('offers')->orderBy('position')->orderBy('name')->get()
                ->map(fn (Category $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'position' => $category->position,
                    'offers' => (int) $category->getAttribute('offers_count'),
                ])->all(),
            'webhooks' => ['stripe' => url('/shop/webhooks/stripe'), 'sumup' => url('/shop/webhooks/sumup')],
        ]);
    }

    // ---- offers ---------------------------------------------------------------------------------------------------

    public function offers(): JsonResponse
    {
        return new JsonResponse(['offers' => Offer::query()->with(['egg:id,name', 'location:id,short', 'category:id,name'])
            ->orderBy('position')->orderBy('id')->get()->map(fn (Offer $offer): array => $this->offer($offer))->all()]);
    }

    public function saveOffer(Request $request, ?int $offer = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_cents' => ['required', 'integer', 'min:'.ShopService::MIN_PAYMENT],
            'duration_days' => ['required', 'integer', 'between:1,365'],
            'egg_id' => ['required', 'integer', 'exists:eggs,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'category_id' => ['nullable', 'integer', 'exists:shop_categories,id'],
            'memory' => ['required', 'integer', 'min:64'],
            'disk' => ['required', 'integer', 'min:64'],
            'cpu' => ['required', 'integer', 'min:0'],
            'database_limit' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'allocation_limit' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'backup_limit' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'stock' => ['nullable', 'integer', 'min:0'],
            'position' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'environment' => ['nullable', 'string', 'max:4000'],
            'enabled' => ['boolean'],
            'featured' => ['boolean'],
        ]);

        $environment = EggVariables::parse((string) ($data['environment'] ?? ''), Egg::query()->findOrFail((int) $data['egg_id']));
        $model = $offer !== null ? Offer::query()->findOrFail($offer) : new Offer;
        $model->fill([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'price_cents' => (int) $data['price_cents'],
            'duration_days' => (int) $data['duration_days'],
            'egg_id' => (int) $data['egg_id'],
            'location_id' => (int) $data['location_id'],
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
            'memory' => (int) $data['memory'],
            'disk' => (int) $data['disk'],
            'cpu' => (int) $data['cpu'],
            'database_limit' => (int) ($data['database_limit'] ?? 0),
            'allocation_limit' => (int) ($data['allocation_limit'] ?? 0),
            'backup_limit' => (int) ($data['backup_limit'] ?? 0),
            'stock' => isset($data['stock']) ? (int) $data['stock'] : null,
            'position' => (int) ($data['position'] ?? 0),
            'environment' => $environment === [] ? null : $environment,
            'enabled' => (bool) ($data['enabled'] ?? false),
            'featured' => (bool) ($data['featured'] ?? false),
        ])->save();

        return new JsonResponse($this->offer($model->load(['egg:id,name', 'location:id,short', 'category:id,name'])), $offer === null ? 201 : 200);
    }

    public function deleteOffer(int $offer): JsonResponse
    {
        // What people already bought keeps its own copy of the name, the price and the duration.
        Offer::query()->findOrFail($offer)->delete();

        return new JsonResponse(null, 204);
    }

    /** The same change on several offers: delete them, put them on sale or not, put them forward or not. */
    public function bulkOffers(Request $request): JsonResponse
    {
        $data = $request->validate([
            'offers' => ['required', 'array', 'min:1', 'max:1000'],
            'offers.*' => ['integer'],
            'action' => ['required', 'in:delete,enable,disable,feature,unfeature'],
            'clean_categories' => ['boolean'],
        ]);
        $query = Offer::query()->whereIn('id', $data['offers']);
        $count = (clone $query)->count();
        $removed = 0;

        if ($data['action'] === 'delete') {
            $categories = (clone $query)->whereNotNull('category_id')->pluck('category_id')->unique();
            $query->delete();
            if ($data['clean_categories'] ?? false) {
                $removed = Category::query()->whereIn('id', $categories)
                    ->whereNotIn('id', Offer::query()->whereNotNull('category_id')->select('category_id'))->delete();
            }
        } elseif (in_array($data['action'], ['enable', 'disable'], true)) {
            $query->update(['enabled' => $data['action'] === 'enable']);
        } else {
            $query->update(['featured' => $data['action'] === 'feature']);
        }

        return new JsonResponse(['count' => $count, 'categories_removed' => $removed]);
    }

    // ---- categories -----------------------------------------------------------------------------------------------

    public function saveCategory(Request $request, ?int $category = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'position' => ['nullable', 'integer', 'min:0', 'max:65000'],
        ]);
        $model = $category !== null ? Category::query()->findOrFail($category) : new Category;
        $model->fill(['name' => mb_trim($data['name']), 'position' => (int) ($data['position'] ?? 0)])->save();

        return new JsonResponse(['id' => $model->id], $category === null ? 201 : 200);
    }

    public function deleteCategory(int $category): JsonResponse
    {
        // The offers of the category stay on sale, without a category.
        Offer::query()->where('category_id', $category)->update(['category_id' => null]);
        Category::query()->findOrFail($category)->delete();

        return new JsonResponse(null, 204);
    }

    // ---- generator ------------------------------------------------------------------------------------------------

    /**
     * Shows the offers that would be made (confirm false), or makes them: 3 or 4 formulas for each game, with the
     * memory, disk and CPU that suit it, a price from the memory, and their category. An offer that exists already
     * (same egg, place and memory) is not made twice; an egg with a variable nobody can fill is left out.
     */
    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'eggs' => ['required', 'array', 'min:1', 'max:50'],
            'eggs.*' => ['integer', 'exists:eggs,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'tiers' => ['required', 'in:3,4'],
            'price_per_gb_cents' => ['required', 'integer', 'min:1'],
            'minimum_cents' => ['required', 'integer', 'min:'.ShopService::MIN_PAYMENT],
            'duration_days' => ['required', 'integer', 'between:1,365'],
            'categories' => ['boolean'],
            'enable' => ['boolean'],
            'confirm' => ['boolean'],
        ]);

        $required = EggVariables::requiredByEgg();
        $plan = [];
        foreach (Egg::query()->with('tags')->whereIn('id', $data['eggs'])->orderBy('name')->get() as $egg) {
            if (isset($required[$egg->id])) {
                continue;
            }
            $kind = OfferGame::of($egg);
            $label = $kind === 'minecraft' && mb_stripos($egg->name, 'minecraft') === false ? 'Minecraft '.mb_trim($egg->name) : mb_trim($egg->name);
            foreach (OfferGame::tiers($kind, (int) $data['tiers']) as $tier) {
                $plan[] = $tier + [
                    'egg_id' => $egg->id,
                    'kind' => $kind,
                    'category' => $kind === 'minecraft' ? 'Minecraft' : $label,
                    'offer' => mb_substr($label.' '.$tier['name'], 0, 80),
                    'price_cents' => OfferGame::price($tier['memory'], (int) $data['price_per_gb_cents'], (int) $data['minimum_cents']),
                    'featured' => $tier['name'] === 'Standard',
                    'exists' => Offer::query()->where('egg_id', $egg->id)->where('location_id', $data['location_id'])->where('memory', $tier['memory'])->exists(),
                ];
            }
        }

        if (! ($data['confirm'] ?? false)) {
            return new JsonResponse(['plan' => $plan]);
        }

        $made = 0;
        DB::transaction(function () use ($plan, $data, &$made): void {
            $position = (int) Offer::query()->max('position');
            $categories = [];
            foreach ($plan as $row) {
                if ($row['exists']) {
                    continue;
                }
                $categoryId = null;
                if ($data['categories'] ?? false) {
                    $categories[$row['category']] ??= Category::query()->firstOrCreate(
                        ['name' => $row['category']],
                        ['position' => (int) Category::query()->max('position') + 1],
                    )->id;
                    $categoryId = $categories[$row['category']];
                }
                Offer::query()->create([
                    'name' => $row['offer'],
                    'price_cents' => $row['price_cents'],
                    'duration_days' => (int) $data['duration_days'],
                    'egg_id' => $row['egg_id'],
                    'location_id' => (int) $data['location_id'],
                    'category_id' => $categoryId,
                    'memory' => $row['memory'],
                    'disk' => $row['disk'],
                    'cpu' => $row['cpu'],
                    'database_limit' => $row['databases'],
                    'allocation_limit' => $row['ports'],
                    'backup_limit' => $row['backups'],
                    'position' => ++$position,
                    'enabled' => (bool) ($data['enable'] ?? false),
                    'featured' => $row['featured'],
                ]);
                $made++;
            }
        });

        return new JsonResponse(['made' => $made, 'skipped' => count($plan) - $made]);
    }

    // ---- orders ---------------------------------------------------------------------------------------------------

    public function orders(Request $request): JsonResponse
    {
        $status = in_array($request->query('status'), Order::STATUSES, true) ? (string) $request->query('status') : null;
        $page = Order::query()->with(['user:id,username', 'server:id,uuidShort,name'])
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')->paginate(50);

        return new JsonResponse([
            'orders' => collect($page->items())->map(fn (Order $order): array => [
                'id' => $order->id,
                'user' => $order->user?->username,
                'name' => $order->offer_name,
                'status' => $order->status,
                'custom' => $order->isCustom(),
                'price_cents' => $order->price_cents,
                'monthly_cents' => $order->resource_cents,
                'duration_days' => $order->duration_days,
                'renewals' => $order->renewals,
                'expires_at' => $order->expires_at?->toAtomString(),
                'created_at' => $order->created_at?->toAtomString(),
                'server' => $order->server !== null ? ['identifier' => $order->server->uuidShort, 'name' => $order->server->name] : null,
            ])->all(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function orderAction(Request $request, int $order): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:renew,cancel,refund'],
            'amount_cents' => ['nullable', 'integer', 'min:0'],
        ]);
        $model = Order::query()->findOrFail($order);

        match ($data['action']) {
            'renew' => $this->shop->adminRenew($model),
            'cancel' => $this->shop->adminCancel($model),
            default => $this->shop->adminRefund($model, isset($data['amount_cents']) ? (int) $data['amount_cents'] : $model->price_cents),
        };

        return new JsonResponse(['status' => $model->refresh()->status]);
    }

    /** Deletes an order and, when it has one, its server (this removes the server from its node). */
    public function deleteOrder(int $order, DeletesServers $deletion): JsonResponse
    {
        $model = Order::query()->findOrFail($order);
        $server = $model->server_id === null ? null : Server::query()->find($model->server_id);
        if ($server instanceof Server) {
            try {
                $deletion->delete($server);
            } catch (Throwable $exception) {
                report($exception);

                throw new DisplayException(trans('ext-mi-shop::messages.errors.delete_failed', ['reason' => $exception->getMessage()]));
            }
        }
        $model->delete();

        return new JsonResponse(null, 204);
    }

    // ---- credit ---------------------------------------------------------------------------------------------------

    public function credit(Request $request): JsonResponse
    {
        $page = Transaction::query()->with('user:id,username')->orderByDesc('id')->paginate(50);

        return new JsonResponse([
            'outstanding_cents' => (int) DB::table('shop_wallets')->sum('balance_cents'),
            'transactions' => collect($page->items())->map(fn (Transaction $transaction): array => [
                'id' => $transaction->id,
                'user' => $transaction->user?->username,
                'type' => $transaction->type,
                'amount_cents' => $transaction->amount_cents,
                'balance_after_cents' => $transaction->balance_after_cents,
                'note' => $transaction->note,
                'at' => $transaction->created_at?->toAtomString(),
            ])->all(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'payments' => Payment::query()->with('user:id,username')->orderByDesc('id')->limit(30)->get()->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'user' => $payment->user?->username,
                'provider' => $payment->provider,
                'status' => $payment->status,
                'amount_cents' => $payment->amount_cents,
                'currency' => $payment->currency,
                'at' => $payment->created_at?->toAtomString(),
            ])->all(),
        ]);
    }

    public function adjust(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user' => ['required', 'string', 'max:191'],
            'amount_cents' => ['required', 'integer', 'not_in:0'],
            'note' => ['required', 'string', 'max:160'],
        ]);
        $user = User::query()->where('username', $data['user'])->orWhere('email', $data['user'])->first();
        if (! $user instanceof User) {
            throw ValidationException::withMessages(['user' => trans('ext-mi-shop::messages.errors.no_such_user')]);
        }
        $staff = $request->user();
        abort_unless($staff instanceof User, 401);

        try {
            $this->shop->adjust($user, (int) $data['amount_cents'], $data['note'], $staff);
        } catch (DisplayException $exception) {
            throw ValidationException::withMessages(['amount_cents' => $exception->getMessage()]);
        }

        return new JsonResponse(['user' => $user->username, 'balance_cents' => $this->shop->balance($user->id)]);
    }

    // ---- resources and custom servers -----------------------------------------------------------------------------

    public function resourceSettings(): JsonResponse
    {
        $items = [];
        foreach (array_keys(ShopSettings::RESOURCES) as $key) {
            $items[] = [
                'key' => $key,
                'price_cents' => $this->settings->resourcePrice($key),
                'max' => $this->settings->resourceMax($key),
                'cmin' => $this->settings->customMin($key),
                'cmax' => $this->settings->customMax($key),
            ];
        }

        return new JsonResponse([
            'enabled' => $this->settings->resourceBillingEnabled(),
            'due_days' => $this->settings->invoiceDueDays(),
            'items' => $items,
            'custom' => [
                'enabled' => $this->settings->customEnabled(),
                'max_per_user' => $this->settings->customMaxPerUser(),
                'eggs' => $this->settings->customEggIds(),
                'locations' => $this->settings->customLocationIds(),
            ],
        ]);
    }

    public function saveResourceSettings(Request $request): JsonResponse
    {
        $keys = implode(',', array_keys(ShopSettings::RESOURCES));
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'due_days' => ['required', 'integer', 'between:1,60'],
            'items' => ['required', 'array'],
            'items.*.key' => ['required', 'string', 'in:'.$keys],
            'items.*.price_cents' => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.max' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.cmin' => ['required', 'integer', 'min:0', 'max:100000'],
            'items.*.cmax' => ['required', 'integer', 'min:0', 'max:100000'],
            'custom.enabled' => ['required', 'boolean'],
            'custom.max_per_user' => ['required', 'integer', 'min:0', 'max:1000'],
            'custom.eggs' => ['present', 'array'],
            'custom.eggs.*' => ['integer', 'exists:eggs,id'],
            'custom.locations' => ['present', 'array'],
            'custom.locations.*' => ['integer', 'exists:locations,id'],
        ]);

        $this->settings->set('res_enabled', (bool) $data['enabled']);
        $this->settings->set('res_due_days', (int) $data['due_days']);
        foreach ($data['items'] as $item) {
            $this->settings->set('res_'.$item['key'].'_price', (int) $item['price_cents']);
            $this->settings->set('res_'.$item['key'].'_max', (int) $item['max']);
            $this->settings->set('res_'.$item['key'].'_cmin', (int) $item['cmin']);
            $this->settings->set('res_'.$item['key'].'_cmax', (int) $item['cmax']);
        }
        $this->settings->set('res_custom_enabled', (bool) $data['custom']['enabled']);
        $this->settings->set('res_custom_max_per_user', (int) $data['custom']['max_per_user']);
        $this->settings->set('res_custom_eggs', array_values(array_unique(array_map(intval(...), $data['custom']['eggs']))));
        $this->settings->set('res_custom_locations', array_values(array_unique(array_map(intval(...), $data['custom']['locations']))));

        return $this->resourceSettings();
    }

    /** @return array<string, mixed> */
    private function offer(Offer $offer): array
    {
        return [
            'id' => $offer->id,
            'name' => $offer->name,
            'description' => $offer->description,
            'price_cents' => $offer->price_cents,
            'duration_days' => $offer->duration_days,
            'egg_id' => $offer->egg_id,
            'egg' => $offer->egg?->name,
            'location_id' => $offer->location_id,
            'location' => $offer->location?->short,
            'category_id' => $offer->category_id,
            'category' => $offer->category?->name,
            'memory' => $offer->memory,
            'disk' => $offer->disk,
            'cpu' => $offer->cpu,
            'database_limit' => $offer->database_limit,
            'allocation_limit' => $offer->allocation_limit,
            'backup_limit' => $offer->backup_limit,
            'stock' => $offer->stock,
            'position' => $offer->position,
            'environment' => collect($offer->environment ?? [])->map(fn ($value, $name): string => $name.'='.$value)->implode("\n"),
            'enabled' => $offer->enabled,
            'featured' => $offer->featured,
        ];
    }
}
