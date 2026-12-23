<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Services\Payments;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use ModernIndigo\Shop\Models\Payment;
use ModernIndigo\Shop\Services\ShopSettings;
use Pterodactyl\Exceptions\DisplayException;

/**
 * Stripe Checkout: the person pays on a page of Stripe, the card details never reach the panel.
 */
class StripeProvider implements PaymentProvider
{
    private const string API = 'https://api.stripe.com/v1';

    /** How old a call from Stripe may be, in seconds. */
    private const int TOLERANCE = 300;

    public function __construct(private readonly ShopSettings $settings) {}

    public function code(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Stripe';
    }

    public function configured(): bool
    {
        return $this->settings->has('stripe_secret');
    }

    public function createCheckout(Payment $payment, string $successUrl, string $cancelUrl, string $description): array
    {
        $response = Http::asForm()->timeout(15)->withBasicAuth((string) $this->settings->get('stripe_secret'), '')
            ->post(self::API.'/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
                'client_reference_id' => $payment->token,
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => mb_strtolower($payment->currency),
                        'unit_amount' => $payment->amount_cents,
                        'product_data' => ['name' => mb_substr($description, 0, 120)],
                    ],
                ]],
            ]);

        if (! $response->successful() || ! is_string($response->json('id')) || ! is_string($response->json('url'))) {
            Log::warning('Stripe refused to open a payment.', ['status' => $response->status(), 'error' => $response->json('error.message')]);

            throw new DisplayException(trans('ext-mi-shop::messages.errors.provider_refused', ['provider' => 'Stripe']));
        }

        return ['ref' => (string) $response->json('id'), 'url' => (string) $response->json('url')];
    }

    public function status(Payment $payment): string
    {
        if (! $payment->provider_ref) {
            return self::PENDING;
        }

        $response = Http::timeout(15)->withBasicAuth((string) $this->settings->get('stripe_secret'), '')
            ->get(self::API.'/checkout/sessions/'.rawurlencode($payment->provider_ref));
        if (! $response->successful()) {
            return self::PENDING;
        }

        if ($response->json('payment_status') === 'paid') {
            $matches = (int) $response->json('amount_total') === $payment->amount_cents
                && mb_strtoupper((string) $response->json('currency')) === $payment->currency;

            return $matches ? self::PAID : self::FAILED;
        }

        return $response->json('status') === 'expired' ? self::FAILED : self::PENDING;
    }

    /**
     * The payment a call from Stripe is about, if the call really comes from Stripe: the signature is checked with the
     * secret of the webhook, and the call is only used to know which payment to ask Stripe about.
     */
    public function paymentFromWebhook(string $payload, ?string $header): ?Payment
    {
        $secret = $this->settings->get('stripe_webhook_secret');
        if (! is_string($secret) || $secret === '' || ! $header || ! $this->signatureIsValid($payload, $header, $secret)) {
            return null;
        }

        $event = json_decode($payload, true);
        if (! is_array($event) || ! in_array($event['type'] ?? '', ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            return null;
        }

        $ref = $event['data']['object']['id'] ?? null;

        return is_string($ref) ? Payment::query()->where('provider', 'stripe')->where('provider_ref', $ref)->first() : null;
    }

    public function signatureIsValid(string $payload, string $header, string $secret, ?int $now = null): bool
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', mb_trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if (! $timestamp || $signatures === [] || abs(($now ?? time()) - $timestamp) > self::TOLERANCE) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
