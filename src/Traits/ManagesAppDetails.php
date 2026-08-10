<?php

namespace Asciisd\Cashier\Traits;

use Illuminate\Support\Str;

trait ManagesAppDetails
{
    /**
     * The application / product details.
     */
    public static array $details = [];

    /**
     * The e-mail addresses of all the application's developers.
     */
    public static array $developers = [];

    /**
     * Define the application information.
     */
    public static function details(array $details): void
    {
        static::$details = $details;
    }

    /**
     * Get the product name from the application information.
     */
    public static function product(): string
    {
        return static::generateInvoicesWith()['product'];
    }

    /**
     * Get the invoice data payload for the given billable entity.
     *
     * @param  mixed  $billable  Reserved for applications that override this method.
     */
    public static function invoiceDataFor(mixed $billable = null): array
    {
        return static::generateInvoicesWith();
    }

    /**
     * Get the invoice meta information, such as product, etc.
     *
     * Every key the bundled receipt views reference is guaranteed to be
     * present so that the views never hit an undefined variable.
     */
    public static function generateInvoicesWith(): array
    {
        return array_merge(static::invoiceDefaults(), array_filter(
            static::$details, static fn ($value) => ! is_null($value)
        ));
    }

    /**
     * The fallback values used when the application has not defined its details.
     */
    protected static function invoiceDefaults(): array
    {
        $name = config('app.name') ?: 'Vendor';

        return [
            'vendor' => $name,
            'product' => $name,
            'street' => '',
            'location' => '',
            'phone' => '',
            'email' => '',
            'url' => url('/'),
            'primary_color' => '#F04D23',
        ];
    }

    /**
     * Determine if the given e-mail address belongs to a developer.
     */
    public static function developer(string $email): bool
    {
        if (in_array($email, static::$developers)) {
            return true;
        }

        foreach (static::$developers as $developer) {
            if (Str::is($developer, $email)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Set the e-mail addresses that are registered to developers.
     */
    public static function developers(array $developers): void
    {
        static::$developers = $developers;
    }
}
