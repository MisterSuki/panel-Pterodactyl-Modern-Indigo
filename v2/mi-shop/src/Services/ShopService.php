<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ModernIndigo\Shop\Models\Offer;
use ModernIndigo\Shop\Models\Order;
use ModernIndigo\Shop\Models\Payment;
use ModernIndigo\Shop\Models\Suspension;
use ModernIndigo\Shop\Models\Transaction;
use ModernIndigo\Shop\Services\Payments\PaymentProvider;
use ModernIndigo\Shop\Services\Payments\PayPalProvider;
use ModernIndigo\Shop\Services\Payments\StripeProvider;
use ModernIndigo\Shop\Services\Payments\SumUpProvider;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;
use Throwable;

/**
 * The shop: the credit of the people, what they buy with it, and the money that comes in to add some.
 *
 * Every amount is a whole number of cents. The credit only changes through move(), one transaction at a time and with
 * the wallet locked, so two things happening at once can never spend the same money twice or make it negative. Money that
 * comes in is settled once (see settle()), and an offer that could not be delivered is always paid back.
 */
class ShopService
{
    /** The smallest payment the providers take, in cents. */
    public const int MIN_PAYMENT = 50;

    /**
     * Payment providers to use instead of the real ones (for the tests).
     *
     * @var array<string, PaymentProvider>|null
     */
    public ?array $providerOverrides = null;

    public function __construct(
        private readonly ShopSettings $settings,
        private readonly ServerProvisioner $provisioner,
        private readonly Suspensions $suspensions,
    ) {}

    /** @return array<string, PaymentProvider> by code */
    public function providers(): array
    {
        return $this->providerOverrides ?? [
            'stripe' => app(StripeProvider::class),
            'paypal' => app(PayPalProvider::class),
            'sumup' => app(SumUpProvider::class),
        ];
    }

    /** @return array<string, PaymentProvider> the providers people can use: switched on and with their keys */
    public function availableProviders(): array
    {
        return array_filter($this->providers(), fn (PaymentProvider $provider): bool => $this->settings->providerSwitchedOn($provider->code()) && $provider->configured());
    }

    public function balance(int $userId): int
    {
        return (int) DB::table('shop_wallets')->where('user_id', $userId)->value('balance_cents');
    }

    /**
     * The only place where the credit changes.
     *
     * @param  array{payment_id?: int|null, order_id?: int|null, staff_id?: int|null}  $refs
     *
     * @throws DisplayException when it would take more than what there is
     */
    public function move(int $userId, string $type, int $amount, ?string $note = null, array $refs = []): Transaction
    {
        return DB::transaction(function () use ($userId, $type, $amount, $note, $refs): Transaction {
            DB::table('shop_wallets')->insertOrIgnore(['user_id' => $userId, 'balance_cents' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $balance = (int) DB::table('shop_wallets')->where('user_id', $userId)->lockForUpdate()->value('balance_cents');

            $after = $balance + $amount;
            if ($after < 0) {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.not_enough_credit'));
            }

            DB::table('shop_wallets')->where('user_id', $userId)->update(['balance_cents' => $after, 'updated_at' => now()]);

            return Transaction::query()->create([
                'user_id' => $userId,
                'type' => $type,
                'amount_cents' => $amount,
                'balance_after_cents' => $after,
                'note' => $note === null ? null : Str::limit($note, 160, ''),
                'payment_id' => $refs['payment_id'] ?? null,
                'order_id' => $refs['order_id'] ?? null,
                'staff_id' => $refs['staff_id'] ?? null,
                'created_at' => now(),
            ]);
        });
    }

    /**
     * A correction of the credit made by a member of the staff.
     *
     * @throws DisplayException
     */
    public function adjust(User $user, int $cents, string $note, User $staff): Transaction
    {
        if ($cents === 0) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.zero_amount'));
        }

        return $this->move($user->id, 'adjust', $cents, $note, ['staff_id' => $staff->id]);
    }

    /**
     * Opens a payment at a provider, to add credit (and to buy an offer or renew an order with it as soon as it arrives).
     *
     * @throws DisplayException
     */
    public function startPayment(User $user, string $providerCode, int $amountCents, ?Offer $buy = null, ?Order $renew = null): Payment
    {
        $this->assertEnabled();
        $provider = $this->availableProviders()[$providerCode] ?? null;
        if (! $provider instanceof PaymentProvider) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.provider_unavailable'));
        }

        if ($buy instanceof Offer || $renew instanceof Order) {
            if ($buy instanceof Offer && ! $buy->isAvailable()) {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.offer_unavailable'));
            }
            if ($renew instanceof Order && $renew->user_id !== $user->id) {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.not_yours'));
            }
            $price = $buy instanceof Offer ? $buy->price_cents : (int) $renew?->price_cents;
            // Only what is missing is asked.
            $amountCents = max(self::MIN_PAYMENT, $price - $this->balance($user->id));
        } elseif ($amountCents < $this->settings->minTopup() || $amountCents > $this->settings->maxTopup()) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.topup_range', [
                'min' => $this->format($this->settings->minTopup()),
                'max' => $this->format($this->settings->maxTopup()),
            ]));
        }

        $payment = Payment::query()->create([
            'token' => Str::random(40),
            'user_id' => $user->id,
            'provider' => $provider->code(),
            'amount_cents' => $amountCents,
            'currency' => $this->settings->currency(),
            'status' => Payment::PENDING,
            'buy_offer_id' => $buy?->id,
            'renew_order_id' => $renew?->id,
        ]);

        $back = url('/shop/return/'.$provider->code()).'?p='.$payment->token;

        try {
            $checkout = $provider->createCheckout($payment, $back, $back.'&cancel=1', config('app.name', 'Panel').' - credit');
        } catch (Throwable $exception) {
            $payment->update(['status' => Payment::FAILED]);

            throw $exception;
        }

        $payment->update(['provider_ref' => $checkout['ref'], 'checkout_url' => $checkout['url']]);

        return $payment;
    }

    /**
     * Asks the provider where a payment stands and, if it is paid, adds the credit once and only once: whoever comes
     * first (the person coming back, the call of the provider) does it. The offer or renewal waiting for the money is
     * then made.
     *
     * @return string one of PaymentProvider::PAID, PENDING, FAILED
     */
    public function settle(Payment $payment): string
    {
        if ($payment->status === Payment::PAID) {
            return PaymentProvider::PAID;
        }
        if ($payment->status !== Payment::PENDING) {
            return PaymentProvider::FAILED;
        }

        $provider = $this->providers()[$payment->provider] ?? null;
        if (! $provider instanceof PaymentProvider) {
            return PaymentProvider::PENDING;
        }

        try {
            $status = $provider->status($payment);
        } catch (Throwable $exception) {
            Log::warning('A payment could not be checked.', ['payment' => $payment->id, 'error' => $exception->getMessage()]);

            return PaymentProvider::PENDING;
        }

        if ($status === PaymentProvider::FAILED) {
            Payment::query()->whereKey($payment->id)->where('status', Payment::PENDING)->update(['status' => Payment::FAILED]);

            return PaymentProvider::FAILED;
        }
        if ($status !== PaymentProvider::PAID) {
            return PaymentProvider::PENDING;
        }

        $credited = DB::transaction(function () use ($payment, $provider): bool {
            $fresh = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
            if (! $fresh instanceof Payment || $fresh->status !== Payment::PENDING) {
                return false;
            }
            $fresh->update(['status' => Payment::PAID, 'paid_at' => now()]);
            $this->move($fresh->user_id, 'topup', $fresh->amount_cents, $provider->label(), ['payment_id' => $fresh->id]);

            return true;
        });

        if ($credited) {
            $this->runIntent($payment->refresh());
        }

        return PaymentProvider::PAID;
    }

    /**
     * What the person wanted to do with the money: buy an offer or renew an order. If it cannot be done (the offer sold
     * out meanwhile...) the money stays as credit.
     */
    private function runIntent(Payment $payment): void
    {
        $user = User::query()->find($payment->user_id);
        if (! $user instanceof User) {
            return;
        }

        try {
            if ($payment->buy_offer_id && ($offer = Offer::query()->find($payment->buy_offer_id)) instanceof Offer) {
                $this->purchase($user, $offer);
            } elseif ($payment->renew_order_id && ($order = Order::query()->find($payment->renew_order_id)) instanceof Order) {
                $this->renew($user, $order);
            }
        } catch (Throwable $exception) {
            Log::warning('The purchase that waited for a payment could not be made.', ['payment' => $payment->id, 'error' => $exception->getMessage()]);
        }
    }

    /**
     * Buys an offer with the credit. The credit is taken first; if the server then cannot be made, it is given back.
     *
     * @throws DisplayException
     */
    public function purchase(User $user, Offer $offer): Order
    {
        $this->assertEnabled();

        [$order, $offer] = DB::transaction(function () use ($user, $offer): array {
            $offer = Offer::query()->whereKey($offer->id)->lockForUpdate()->first();
            if (! $offer instanceof Offer || ! $offer->isAvailable()) {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.offer_unavailable'));
            }

            $order = Order::query()->create([
                'user_id' => $user->id,
                'offer_id' => $offer->id,
                'offer_name' => $offer->name,
                'status' => Order::PROVISIONING,
                'price_cents' => $offer->price_cents,
                'duration_days' => $offer->duration_days,
                // The resources of the offer are the floor the client cannot go below, kept so a later change of the
                // offer does not move it.
                'base_resources' => [
                    'memory' => $offer->memory,
                    'disk' => $offer->disk,
                    'cpu' => $offer->cpu,
                    'database_limit' => $offer->database_limit,
                    'backup_limit' => $offer->backup_limit,
                    'allocation_limit' => $offer->allocation_limit,
                ],
            ]);
            $this->move($user->id, 'purchase', -$offer->price_cents, $offer->name, ['order_id' => $order->id]);
            if ($offer->stock !== null) {
                $offer->decrement('stock');
            }

            return [$order, $offer];
        });

        try {
            $serverId = $this->provisioner->provision($user, $offer)->id;
        } catch (Throwable $exception) {
            report($exception);
            $this->giveBack($order, $offer);

            throw new DisplayException($user->root_admin
                ? trans('ext-mi-shop::messages.errors.not_made_admin', ['reason' => $exception->getMessage()])
                : trans('ext-mi-shop::messages.errors.not_made'));
        }

        $order->update(['server_id' => $serverId, 'status' => Order::ACTIVE, 'expires_at' => now()->addDays($order->duration_days)]);

        return $order->refresh();
    }

    /**
     * Pays for another period of an order. If the server was suspended because the time had ended, it is given back.
     *
     * @throws DisplayException
     */
    public function renew(User $user, Order $order): Order
    {
        $this->assertEnabled();

        $order = DB::transaction(function () use ($user, $order): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->first();
            if (! $order instanceof Order || $order->user_id !== $user->id || ! in_array($order->status, [Order::ACTIVE, Order::EXPIRED], true) || ! $order->server_id) {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.cannot_renew'));
            }
            if ($order->isCustom()) {
                throw new DisplayException(trans('ext-mi-shop::messages.errors.monthly_no_renew'));
            }

            $this->move($user->id, 'renewal', -$order->price_cents, $order->offer_name, ['order_id' => $order->id]);
            $from = $order->expires_at !== null && $order->expires_at->isFuture() ? $order->expires_at : now();
            $order->update([
                'status' => Order::ACTIVE,
                'expires_at' => $from->copy()->addDays($order->duration_days),
                'renewals' => $order->renewals + 1,
            ]);

            return $order;
        });

        $this->suspensions->lift($order->server_id, [Suspension::EXPIRED]);

        return $order->refresh();
    }

    /**
     * Cancels an order: the server is suspended (nothing is deleted) and it stops being billed.
     *
     * @throws DisplayException
     */
    public function cancel(User $user, Order $order): Order
    {
        if ($order->user_id !== $user->id) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.not_yours'));
        }
        if (! in_array($order->status, [Order::ACTIVE, Order::EXPIRED], true)) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.cannot_cancel'));
        }

        return $this->adminCancel($order);
    }

    /**
     * Admin: extends an order for another period without charging, and gives the server back whatever the reason it was
     * suspended. A custom (monthly) server is only made active again.
     */
    public function adminRenew(Order $order): Order
    {
        $from = $order->expires_at !== null && $order->expires_at->isFuture() ? $order->expires_at : now();
        $order->update([
            'status' => Order::ACTIVE,
            'expires_at' => $order->isCustom() ? null : $from->copy()->addDays($order->duration_days),
            'renewals' => $order->renewals + 1,
        ]);
        $this->suspensions->lift($order->server_id);

        return $order->refresh();
    }

    /** Admin (and the buyer, through cancel()): suspends the server, nothing deleted, and stops the billing. */
    public function adminCancel(Order $order): Order
    {
        $this->suspensions->suspend($order->server_id, Suspension::CANCELLED);
        $order->update(['status' => Order::CANCELLED, 'resource_cents' => 0]);

        return $order->refresh();
    }

    /** Admin: gives an amount back to the buyer's credit and cancels the order. */
    public function adminRefund(Order $order, int $cents): Order
    {
        if ($cents > 0) {
            $this->move($order->user_id, 'refund', $cents, $order->offer_name.' (refund)', ['order_id' => $order->id]);
        }
        if (in_array($order->status, [Order::ACTIVE, Order::EXPIRED], true)) {
            $this->adminCancel($order);
        }

        return $order->refresh();
    }

    /**
     * Suspends the servers that are not paid for any more. A server that cannot be reached is tried again next time.
     *
     * @return int how many servers were suspended
     */
    public function expireDue(): int
    {
        $count = 0;
        $due = Order::query()->whereIn('status', [Order::ACTIVE, Order::EXPIRED])
            ->whereNotNull('offer_id')->whereNotNull('server_id')->where('expires_at', '<=', now())->get();

        foreach ($due as $order) {
            /** @var Order $order */
            if ($this->suspensions->suspend($order->server_id, Suspension::EXPIRED)) {
                $count++;
            }
            if ($order->status !== Order::EXPIRED) {
                $order->update(['status' => Order::EXPIRED]);
                $this->tellExpired($order);
            }
        }

        return $count;
    }

    /** In the bell of the buyer (extension mi-notify), as on 1.x: the server was suspended, its time ran out. */
    private function tellExpired(Order $order): void
    {
        $notifier = 'ModernIndigo\\Notify\\Services\\Notifier';
        $buyer = User::query()->where('id', $order->user_id)->first();
        if (! class_exists($notifier) || ! $buyer instanceof User) {
            return;
        }
        try {
            $name = (string) (DB::table('servers')->where('id', $order->server_id)->value('name') ?? $order->offer_name);
            app($notifier)->textToUser($buyer, 'shop_expired', ['name' => $name], 'warning', '/account/shop');
        } catch (\Throwable $exception) {
            Log::info('The end of a server bought in the shop could not be told.', ['order' => $order->id, 'error' => $exception->getMessage()]);
        }
    }

    private function giveBack(Order $order, Offer $offer): void
    {
        DB::transaction(function () use ($order, $offer): void {
            $this->move($order->user_id, 'refund', $order->price_cents, $order->offer_name.' (not delivered)', ['order_id' => $order->id]);
            $order->update(['status' => Order::FAILED]);
            if ($offer->stock !== null) {
                Offer::query()->whereKey($offer->id)->increment('stock');
            }
        });
    }

    /** @throws DisplayException */
    private function assertEnabled(): void
    {
        if (! $this->settings->enabled()) {
            throw new DisplayException(trans('ext-mi-shop::messages.errors.closed'));
        }
    }

    /** An amount of cents written for a person, with the currency. */
    public function format(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '').' '.$this->settings->currency();
    }
}
