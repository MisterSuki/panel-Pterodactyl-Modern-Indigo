<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Services\Payments;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use ModernIndigo\Shop\Models\Payment;
use ModernIndigo\Shop\Services\ShopSettings;
use Pterodactyl\Exceptions\DisplayException;

/**
 * PayPal Checkout (orders API): the person approves the payment on PayPal, then the panel captures it.
 */
class PayPalProvider implements PaymentProvider
{
    public function __construct(private readonly ShopSettings $settings) {}

    public function code(): string
    {
        return 'paypal';
    }

    public function label(): string
    {
        return 'PayPal';
    }

    public function configured(): bool
    {
        return $this->settings->has('paypal_client_id') && $this->settings->has('paypal_secret');
    }

    public function createCheckout(Payment $payment, string $successUrl, string $cancelUrl, string $description): array
    {
        $response = $this->api()->withHeaders(['PayPal-Request-Id' => $payment->token])->post($this->base().'/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $payment->token,
                'custom_id' => $payment->token,
                'description' => mb_substr($description, 0, 120),
                'amount' => ['currency_code' => $payment->currency, 'value' => $this->format($payment->amount_cents)],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'return_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
            ]]],
        ]);

        $link = collect($response->json('links') ?? [])->first(fn ($link): bool => is_array($link) && in_array($link['rel'] ?? '', ['payer-action', 'approve'], true));
        if (! $response->successful() || ! is_string($response->json('id')) || ! is_array($link)) {
            Log::warning('PayPal refused to open a payment.', ['status' => $response->status(), 'error' => $response->json('message')]);

            throw new DisplayException(trans('ext-mi-shop::messages.errors.provider_refused', ['provider' => 'PayPal']));
        }

        return ['ref' => (string) $response->json('id'), 'url' => (string) $link['href']];
    }

    public function status(Payment $payment): string
    {
        if (! $payment->provider_ref) {
            return self::PENDING;
        }

        $order = $this->api()->get($this->base().'/v2/checkout/orders/'.rawurlencode($payment->provider_ref));
        if (! $order->successful()) {
            return self::PENDING;
        }

        // The person approved: the money is taken now. Capturing twice is harmless, PayPal answers with the first one.
        if ($order->json('status') === 'APPROVED') {
            $order = $this->api()->withHeaders(['PayPal-Request-Id' => $payment->token.'-capture'])
                ->withBody('{}', 'application/json')
                ->post($this->base().'/v2/checkout/orders/'.rawurlencode($payment->provider_ref).'/capture');
            if (! $order->successful()) {
                return self::PENDING;
            }
        }

        if ($order->json('status') === 'COMPLETED') {
            $capture = $order->json('purchase_units.0.payments.captures.0');
            $matches = is_array($capture)
                && ($capture['status'] ?? '') === 'COMPLETED'
                && ($capture['amount']['value'] ?? '') === $this->format($payment->amount_cents)
                && ($capture['amount']['currency_code'] ?? '') === $payment->currency;

            return $matches ? self::PAID : self::FAILED;
        }

        return $order->json('status') === 'VOIDED' ? self::FAILED : self::PENDING;
    }

    private function base(): string
    {
        return $this->settings->get('paypal_sandbox') ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    }

    private function format(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    /** A request signed in with a fresh access token. */
    private function api(): PendingRequest
    {
        $token = Http::asForm()->timeout(15)
            ->withBasicAuth((string) $this->settings->get('paypal_client_id'), (string) $this->settings->get('paypal_secret'))
            ->post($this->base().'/v1/oauth2/token', ['grant_type' => 'client_credentials']);

        if (! $token->successful() || ! is_string($token->json('access_token'))) {
            Log::warning('PayPal did not give an access token.', ['status' => $token->status()]);

            throw new DisplayException(trans('ext-mi-shop::messages.errors.provider_unreachable', ['provider' => 'PayPal']));
        }

        return Http::acceptJson()->asJson()->timeout(15)->withToken((string) $token->json('access_token'));
    }
}
