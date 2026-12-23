<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Services\Payments;

use ModernIndigo\Shop\Models\Payment;

/**
 * A way to be paid. The panel never trusts what the browser says about a payment: it asks the provider itself, and only
 * believes it when the amount and the currency are the ones that were asked.
 */
interface PaymentProvider
{
    public const string PAID = 'paid';

    public const string PENDING = 'pending';

    public const string FAILED = 'failed';

    public function code(): string;

    public function label(): string;

    /** Whether the keys needed to use it have been given. */
    public function configured(): bool;

    /**
     * Opens a payment page at the provider.
     *
     * @return array{ref: string, url: string}
     *
     * @throws \Pterodactyl\Exceptions\DisplayException
     */
    public function createCheckout(Payment $payment, string $successUrl, string $cancelUrl, string $description): array;

    /** @return string one of self::PAID, self::PENDING, self::FAILED */
    public function status(Payment $payment): string;
}
