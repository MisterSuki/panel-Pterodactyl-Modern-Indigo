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
 * SumUp hosted checkout: the person pays on a page of SumUp.
 */
class SumUpProvider implements PaymentProvider
{
    private const string API = 'https://api.sumup.com/v0.1';

    public function __construct(private readonly ShopSettings $settings) {}

    public function code(): string
    {
        return 'sumup';
    }

    public function label(): string
    {
        return 'SumUp';
    }

    public function configured(): bool
    {
        return $this->settings->has('sumup_api_key') && $this->settings->has('sumup_merchant_code');
    }

    public function createCheckout(Payment $payment, string $successUrl, string $cancelUrl, string $description): array
    {
        $response = $this->api()->post(self::API.'/checkouts', [
            'checkout_reference' => $payment->token,
            'amount' => round($payment->amount_cents / 100, 2),
            'currency' => $payment->currency,
            'merchant_code' => $this->settings->get('sumup_merchant_code'),
            'description' => mb_substr($description, 0, 120),
            'redirect_url' => $successUrl,
            'hosted_checkout' => ['enabled' => true],
        ]);

        if (! $response->successful() || ! is_string($response->json('id')) || ! is_string($response->json('hosted_checkout_url'))) {
            Log::warning('SumUp refused to open a payment.', ['status' => $response->status(), 'error' => $response->json('message')]);

            throw new DisplayException(trans('ext-mi-shop::messages.errors.provider_refused', ['provider' => 'SumUp']));
        }

        return ['ref' => (string) $response->json('id'), 'url' => (string) $response->json('hosted_checkout_url')];
    }

    public function status(Payment $payment): string
    {
        if (! $payment->provider_ref) {
            return self::PENDING;
        }

        $response = $this->api()->get(self::API.'/checkouts/'.rawurlencode($payment->provider_ref));
        if (! $response->successful()) {
            return self::PENDING;
        }

        $status = mb_strtoupper((string) $response->json('status'));
        if ($status === 'PAID') {
            $matches = abs((float) $response->json('amount') * 100 - $payment->amount_cents) < 0.5
                && mb_strtoupper((string) $response->json('currency')) === $payment->currency
                && $response->json('checkout_reference') === $payment->token;

            return $matches ? self::PAID : self::FAILED;
        }

        return in_array($status, ['FAILED', 'EXPIRED'], true) ? self::FAILED : self::PENDING;
    }

    /**
     * The payment a call from SumUp is about. SumUp does not sign its calls, so nothing in the call is believed: it only
     * tells which payment to ask SumUp about.
     */
    public function paymentFromWebhook(string $payload): ?Payment
    {
        $event = json_decode($payload, true);
        $ref = is_array($event) ? ($event['id'] ?? $event['payload']['checkout_id'] ?? null) : null;

        return is_string($ref) ? Payment::query()->where('provider', 'sumup')->where('provider_ref', $ref)->first() : null;
    }

    private function api(): PendingRequest
    {
        return Http::acceptJson()->asJson()->timeout(15)->withToken((string) $this->settings->get('sumup_api_key'));
    }
}
