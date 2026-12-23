<?php

declare(strict_types=1);

namespace ModernIndigo\Shop\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use ModernIndigo\Shop\Models\Payment;
use ModernIndigo\Shop\Services\Payments\StripeProvider;
use ModernIndigo\Shop\Services\Payments\SumUpProvider;
use ModernIndigo\Shop\Services\ShopService;

/**
 * Where a person lands after paying at a provider, and the calls of the providers for the people who close their browser
 * before coming back. Nothing in an address or a call is believed: the payment is checked with the provider itself.
 */
class PaymentController
{
    public function __construct(private readonly ShopService $shop) {}

    public function return(Request $request, string $provider): RedirectResponse
    {
        $user = $request->user();
        $payment = $user === null ? null : Payment::query()
            ->where('token', (string) $request->query('p'))
            ->where('provider', $provider)
            ->where('user_id', $user->getAuthIdentifier())
            ->first();

        if (! $payment instanceof Payment) {
            return redirect('/account/shop');
        }
        if ($request->boolean('cancel') && $payment->status === Payment::PENDING) {
            return redirect('/account/shop?payment=cancelled');
        }

        return redirect('/account/shop?payment='.$this->shop->settle($payment));
    }

    public function stripe(Request $request, StripeProvider $stripe): JsonResponse
    {
        $payment = $stripe->paymentFromWebhook($request->getContent(), $request->header('Stripe-Signature'));
        if ($payment instanceof Payment) {
            $this->shop->settle($payment);
        }

        // Always the same answer, so nobody can use this address to find out anything.
        return new JsonResponse(['received' => true]);
    }

    public function sumup(Request $request, SumUpProvider $sumup): JsonResponse
    {
        $payment = $sumup->paymentFromWebhook($request->getContent());
        if ($payment instanceof Payment) {
            $this->shop->settle($payment);
        }

        return new JsonResponse(['received' => true]);
    }
}
