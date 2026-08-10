<?php

namespace Asciisd\Cashier\Http\Controllers;

use Asciisd\Cashier\Cashier;
use Asciisd\Cashier\Http\Requests\ReceiptRequest;
use Asciisd\Cashier\Payment;
use Illuminate\Contracts\View\View;
use Tap\Charge;

class PaymentController
{
    /**
     * Display the form to gather additional payment verification for the given payment.
     */
    public function show(ReceiptRequest $request): View
    {
        $payment = new Payment(
            Charge::retrieve($request->input('tap_id'), Cashier::tapOptions())
        );

        return view('cashier::receipt', [
            'payment' => $payment,
            'redirect' => $request->input('redirect'),
        ] + Cashier::invoiceDataFor($payment->owner()));
    }
}
