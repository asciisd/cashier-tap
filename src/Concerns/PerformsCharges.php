<?php

namespace Asciisd\Cashier\Concerns;

use Asciisd\Cashier\Cashier;
use Asciisd\Cashier\Exceptions\InvalidCustomer;
use Asciisd\Cashier\Exceptions\PaymentActionRequired;
use Asciisd\Cashier\Exceptions\PaymentFailure;
use Asciisd\Cashier\Payment;
use Illuminate\Support\Str;
use Tap\Charge;
use Tap\Refund;
use Tap\TapObject;

trait PerformsCharges
{
    /**
     * Make a "one off" charge on the customer for the given amount.
     *
     * The amount is expressed in major units, the way Tap expects it: 10.5 is
     * ten and a half. Allowed payment methods include 'src_kw.knet',
     * 'src_all', 'src_card' and single use token identifiers.
     *
     * Anything passed through $options wins over the defaults applied here,
     * apart from the amount, source and customer which are derived from the
     * arguments and the billable model itself.
     *
     * @throws PaymentActionRequired
     * @throws PaymentFailure
     * @throws InvalidCustomer
     */
    public function charge(int|float $amount, string $paymentMethod, array $options = []): Payment
    {
        if (! $this->hasTapId()) {
            $this->createAsTapCustomer();
        }

        $defaults = [
            'currency' => $this->preferredCurrency(),
            'reference' => ['transaction' => (string) Str::uuid()],
            'redirect' => ['url' => Cashier::redirectUrl()],
        ];

        // Tap only notifies us out of band when a post URL is present, but an
        // unverified endpoint would accept forged notifications, so the URL is
        // only sent once a webhook secret has been configured.
        if (config('cashier.webhook.secret')) {
            $defaults['post'] = ['url' => Cashier::webhookUrl()];
        }

        $payment = new Payment(
            Charge::create(array_merge($defaults, $options, [
                'amount' => $amount,
                'source' => ['id' => $paymentMethod],
                'customer' => ['id' => $this->tap_id],
            ]), $this->tapOptions())
        );

        $payment->validate();

        return $payment;
    }

    /**
     * Refund a customer for a charge.
     *
     * @return array|Refund|TapObject
     */
    public function refund(string $charge, array $options = []): TapObject|array|Refund
    {
        return Refund::create(
            array_merge($options, ['charge_id' => $charge]),
            $this->tapOptions()
        );
    }
}
