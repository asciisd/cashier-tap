<?php

namespace Asciisd\Cashier\Concerns;

use Asciisd\Cashier\Cashier;
use Tap\Invoice;
use Tap\TapObject;

trait ManagesInvoices
{
    /**
     * List the invoices that exist on the Tap account.
     */
    public static function tapInvoices(int $limit = 25): TapObject|array
    {
        return Invoice::all(['limit' => $limit], Cashier::tapOptions());
    }

    /**
     * Create a hosted Tap invoice for the billable model.
     *
     * The amount is expressed in major units, the way Tap expects it. Anything
     * passed through $options wins over the defaults applied here.
     *
     * @return array|Invoice|TapObject
     */
    public function createTapInvoice(
        int|float $amount,
        string $trading_account,
        ?string $currency = null,
        array $options = []
    ): TapObject|array|Invoice {
        $currency ??= $this->preferredCurrency();

        $defaults = [
            // Tap rejects a due date that is no longer in the future when the
            // request arrives, so leave room for latency and clock drift.
            'due' => now()->addMinutes(5)->getPreciseTimestamp(3),
            'expiry' => now()->addDays(10)->getPreciseTimestamp(3),
            'customer' => [
                'id' => $this->tap_id,
            ],
            'order' => [
                'amount' => $amount,
                'currency' => $currency,
                'items' => [
                    [
                        'amount' => $amount,
                        'currency' => $currency,
                        'description' => 'Deposit on account #'.$trading_account,
                        'name' => 'Deposit',
                        'quantity' => 1,
                    ],
                ],
            ],
            'redirect' => ['url' => Cashier::redirectUrl()],
        ];

        // Mirrors charge(): only ask Tap to post back once the notification can
        // actually be verified against a webhook secret.
        if (config('cashier.webhook.secret')) {
            $defaults['post'] = ['url' => Cashier::webhookUrl()];
        }

        return Invoice::create(array_merge($defaults, $options), Cashier::tapOptions());
    }
}
