<?php

namespace Asciisd\Cashier\Concerns;

use Asciisd\Cashier\Exceptions\InvalidCustomer;
use Tap\TapObject;

trait ManagesPaymentMethods
{
    /**
     * Determines if the customer currently has a payment method.
     */
    public function hasPaymentMethod(): bool
    {
        return (bool) $this->card_brand;
    }

    /**
     * Get the default payment method for the entity.
     *
     * @throws InvalidCustomer
     */
    public function defaultPaymentMethod(): ?string
    {
        if (! $this->hasTapId()) {
            return null;
        }

        $metadata = $this->asTapCustomer()->metadata;

        $default = $metadata instanceof TapObject
            ? ($metadata['default_payment_method'] ?? null)
            : (is_array($metadata) ? ($metadata['default_payment_method'] ?? null) : null);

        // If we can't find a payment method, fall back to Tap's generic card source...
        return $default ?: 'src_card';
    }
}
