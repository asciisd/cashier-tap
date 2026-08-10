<?php

namespace Asciisd\Cashier;

use Asciisd\Cashier\Exceptions\PaymentActionRequired;
use Asciisd\Cashier\Exceptions\PaymentFailure;
use Asciisd\Cashier\Traits\Downloadable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Tap\Charge;
use Tap\TapObject;

class Payment
{
    use Downloadable;

    const array SUCCESS_RESPONSE = ['CAPTURED'];

    const array NEED_MORE_ACTION = ['INITIATED'];

    const array FAILED_RESPONSE = [
        'ABANDONED', 'CANCELLED', 'FAILED', 'DECLINED', 'RESTRICTED', 'VOID', 'TIMEDOUT', 'UNKNOWN', 'NOT CAPTURED',
    ];

    /**
     * The Tap Charge instance.
     */
    protected TapObject|Charge $charge;

    /**
     * Create a new Payment instance.
     */
    public function __construct(TapObject $paymentIntent)
    {
        $this->charge = $paymentIntent;
    }

    /**
     * Read a possibly absent attribute from the underlying charge.
     *
     * Tap only returns the parts of a charge that apply to its current state,
     * so reaching straight through the object graph blows up on, say, a charge
     * that has not been captured yet.
     */
    protected function attribute(string $key, mixed $default = null): mixed
    {
        return data_get($this->charge, $key, $default);
    }

    /**
     * Get the total amount that will be paid.
     */
    public function amount(): string
    {
        return Cashier::formatAmount($this->rawAmount(), $this->attribute('currency'));
    }

    /**
     * Get the raw total amount that will be paid.
     *
     * Tap returns amounts in major units, and three decimal currencies such as
     * KWD may carry fractions, so this must not be narrowed to an integer.
     */
    public function rawAmount(): float
    {
        return (float) $this->attribute('amount', 0);
    }

    /**
     * Get the currency of the charge.
     */
    public function currency(): ?string
    {
        return $this->attribute('currency');
    }

    /**
     * Get the raw Tap status of the charge.
     */
    public function status(): ?string
    {
        return $this->attribute('status');
    }

    /**
     * Determine if the payment needs an extra action like 3D Secure.
     */
    public function requiresAction(): bool
    {
        return in_array($this->status(), self::NEED_MORE_ACTION, true);
    }

    /**
     * Get the URL the customer must be redirected to in order to continue.
     */
    public function actionUrl(): string
    {
        return $this->attribute('transaction.url') ?: url('/', secure: true);
    }

    /**
     * Determine if the payment was cancelled.
     */
    public function isCancelled(): bool
    {
        return $this->status() === 'CANCELLED';
    }

    /**
     * Determine if the payment was successful.
     */
    public function isSucceeded(): bool
    {
        return in_array($this->status(), self::SUCCESS_RESPONSE, true);
    }

    /**
     * Determine if the payment is failed.
     */
    public function isFailure(): bool
    {
        return in_array($this->status(), self::FAILED_RESPONSE, true);
    }

    /**
     * Get the receipt number of the charge, if Tap has issued one yet.
     */
    public function receiptNo(): ?string
    {
        return $this->attribute('receipt.id');
    }

    /**
     * Get the merchant reference recorded against the charge.
     */
    public function reference(): ?string
    {
        return $this->attribute('reference.invoice')
            ?? $this->attribute('reference.transaction')
            ?? $this->attribute('reference.order')
            ?? $this->attribute('id');
    }

    /**
     * Get the last four digits of the card used for the charge.
     */
    public function last4(): string
    {
        return $this->attribute('card.last_four') ?: '0000';
    }

    /**
     * Get the human readable payment method used for the charge.
     */
    public function paymentMethod(): string
    {
        return Str::title($this->attribute('source.payment_method') ?: 'Card');
    }

    public function paymentMethodIcon(): string
    {
        $method = Str::lower(Str::kebab($this->paymentMethod()));

        return url("vendor/cashier/img/invoice/card/{$method}-dark@2x.png");
    }

    public function paymentMethodSvg(): string
    {
        $method = Str::lower(Str::kebab($this->paymentMethod()));

        return url("vendor/cashier/img/invoice/card/svg/{$method}.svg");
    }

    public function statusIcon(): string
    {
        $status = Str::lower($this->status() ?: 'unknown');

        return url("vendor/cashier/img/invoice/status/{$status}.png");
    }

    /**
     * Validate if the payment intent was successful and throw an exception if not.
     *
     * @throws PaymentActionRequired
     * @throws PaymentFailure
     */
    public function validate(): void
    {
        if ($this->isFailure()) {
            throw PaymentFailure::invalidPaymentMethod($this);
        } elseif ($this->requiresAction()) {
            throw PaymentActionRequired::incomplete($this);
        }
    }

    /**
     * Get a Carbon date for the invoice.
     */
    public function date(?string $timezone = null): Carbon
    {
        $created = $this->attribute('transaction.created');

        $carbon = is_null($created) ? Carbon::now() : Carbon::createFromTimestampMs($created);

        return $timezone ? $carbon->setTimezone($timezone) : $carbon;
    }

    /**
     * The Tap Charge instance.
     */
    public function asTapCharge(): Charge|TapObject
    {
        return $this->charge;
    }

    /**
     * The billable model that owns the charge.
     */
    public function owner(): ?Model
    {
        return Cashier::findBillable($this->attribute('customer.id'));
    }

    /**
     * Dynamically get values from the Tap Charge.
     */
    public function __get(string $key): mixed
    {
        return $this->charge->$key;
    }
}
