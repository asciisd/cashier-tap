<?php

namespace Asciisd\Cashier;

use Asciisd\Cashier\Traits\ManagesAppDetails;
use Asciisd\Cashier\Traits\ManagesSupportOptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Money\Currencies\ISOCurrencies;
use Money\Currency;
use Money\Formatter\IntlMoneyFormatter;
use Money\Money;
use NumberFormatter;

class Cashier
{
    use ManagesAppDetails;
    use ManagesSupportOptions;

    /**
     * The Cashier library version.
     */
    const string VERSION = '3.0.1';

    /**
     * The Tap API version.
     */
    const string TAP_VERSION = 'v2';

    /**
     * The custom currency formatter.
     *
     * @var callable|null
     */
    protected static $formatCurrencyUsing;

    /**
     * Indicates if Cashier migrations will be run.
     */
    public static bool $runsMigrations = true;

    /**
     * Indicates if Cashier routes will be registered.
     */
    public static bool $registersRoutes = true;

    /**
     * The default customer model class name.
     */
    public static string $customerModel = 'App\\Models\\User';

    /**
     * Get the default Tap API options.
     */
    public static function tapOptions(array $options = []): array
    {
        return array_merge([
            'api_key' => config('cashier.secret'),
            'tap_version' => static::TAP_VERSION,
        ], $options);
    }

    /**
     * Configure Cashier to not register its migrations.
     */
    public static function ignoreMigrations(): static
    {
        static::$runsMigrations = false;

        return new static;
    }

    /**
     * Configure Cashier to not register its routes.
     */
    public static function ignoreRoutes(): static
    {
        static::$registersRoutes = false;

        return new static;
    }

    /**
     * Set the custom currency formatter.
     */
    public static function formatCurrencyUsing(callable $callback): void
    {
        static::$formatCurrencyUsing = $callback;
    }

    /**
     * Format the given amount into a displayable currency.
     *
     * The amount is expected in major units, the way Tap returns it (10.5 is
     * ten and a half). The multiplier used to convert it into the minor units
     * required by moneyphp is derived from the currency itself, so three
     * decimal currencies such as KWD, BHD, OMR and JOD are handled correctly.
     */
    public static function formatAmount(int|float $amount, ?string $currency = null, ?int $multiplyBy = null): string
    {
        $currency = strtoupper($currency ?: config('cashier.currency') ?: 'USD');

        if (static::$formatCurrencyUsing) {
            return call_user_func(static::$formatCurrencyUsing, $amount, $currency);
        }

        $currencies = new ISOCurrencies;
        $currency = new Currency($currency);

        $multiplyBy ??= $currencies->contains($currency)
            ? 10 ** $currencies->subunitFor($currency)
            : 100;

        $money = new Money((int) round($amount * $multiplyBy), $currency);

        $numberFormatter = new NumberFormatter(
            config('cashier.currency_locale') ?: 'en', NumberFormatter::CURRENCY
        );

        return (new IntlMoneyFormatter($numberFormatter, $currencies))->format($money);
    }

    /**
     * Get the fully qualified URL Tap should redirect the customer back to.
     */
    public static function redirectUrl(): string
    {
        $url = config('cashier.redirect_url') ?: '/tap/receipt';

        if (Str::startsWith($url, ['http://', 'https://'])) {
            return $url;
        }

        return url($url, secure: true);
    }

    /**
     * Get the fully qualified URL Tap should post webhook notifications to.
     */
    public static function webhookUrl(): string
    {
        $path = Route::has('cashier.webhook')
            ? route('cashier.webhook', absolute: false)
            : '/'.trim((string) config('cashier.path', 'tap'), '/').'/webhook';

        return url($path, secure: true);
    }

    /**
     * Generate a receipt link to show the charge receipt on the web.
     */
    public static function receipt(string $receiptId): string
    {
        $url = static::redirectUrl();

        return $url.(str_contains($url, '?') ? '&' : '?').'tap_id='.urlencode($receiptId);
    }

    /**
     * Get the billable entity instance by Tap ID.
     */
    public static function findBillable(?string $tapId): ?Model
    {
        if (empty($tapId)) {
            return null;
        }

        $model = static::$customerModel;

        return (new $model)->newQuery()->where('tap_id', $tapId)->first();
    }

    /**
     * Set the customer model class name.
     */
    public static function useCustomerModel(string $customerModel): void
    {
        static::$customerModel = $customerModel;
    }
}
