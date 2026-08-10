<?php

namespace Asciisd\Cashier\Exceptions;

use Exception;
use Illuminate\Database\Eloquent\Model;

class CustomerAlreadyCreated extends Exception
{
    /**
     * Create a new CustomerAlreadyCreated instance.
     */
    public static function exists(Model $owner): static
    {
        return new static(class_basename($owner)." is already a Tap customer with ID {$owner->getAttribute('tap_id')}.");
    }
}

