<?php

namespace Asciisd\Cashier\Http\Controllers;

use Asciisd\Cashier\Cashier;
use Asciisd\Cashier\Events\TapReceiptSeen;
use Asciisd\Cashier\Http\Requests\ReceiptRequest;
use Asciisd\Cashier\Payment;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tap\Charge;

class ReceiptController
{
    /**
     * Display receipt.
     */
    public function show(ReceiptRequest $request): View
    {
        $payment = new Payment(
            Charge::retrieve($request->input('tap_id'), Cashier::tapOptions())
        );

        $this->assertPaymentIsVisibleTo($request, $payment);

        TapReceiptSeen::dispatch($payment);

        return view('cashier::receipt', ['payment' => $payment] + Cashier::invoiceDataFor($payment->owner()));
    }

    /**
     * Make sure a signed in customer cannot read another customer's receipt.
     *
     * Tap redirects guests back here with nothing but the charge ID, so an
     * unauthenticated visitor is still allowed through, but an authenticated
     * one may only see their own charges.
     */
    protected function assertPaymentIsVisibleTo(ReceiptRequest $request, Payment $payment): void
    {
        $user = $request->user();

        if (! $user instanceof Model) {
            return;
        }

        $owner = $payment->owner();

        if ($owner && ! $owner->is($user)) {
            throw new AccessDeniedHttpException('This receipt does not belong to the authenticated user.');
        }
    }
}
