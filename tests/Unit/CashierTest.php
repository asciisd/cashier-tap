<?php

namespace Asciisd\Cashier\Tests\Unit;

use Asciisd\Cashier\Cashier;
use Asciisd\Cashier\Providers\AppServiceProvider;
use Asciisd\Cashier\Tests\TestCase;

class CashierTest extends TestCase
{
    protected function tearDown(): void
    {
        Cashier::details([]);
        Cashier::sendSupportEmailsTo(null);

        parent::tearDown();
    }

    public function test_it_formats_two_decimal_currencies()
    {
        $this->assertSame('$10.50', Cashier::formatAmount(10.5, 'USD'));
    }

    public function test_it_formats_three_decimal_currencies_without_a_manual_multiplier()
    {
        // KWD, BHD, OMR and JOD carry three decimals; deriving the multiplier
        // from the currency keeps 10.500 from being read as 10.50.
        $this->assertMoney('KWD 10.500', Cashier::formatAmount(10.5, 'KWD'));
        $this->assertMoney('BHD 1.250', Cashier::formatAmount(1.25, 'BHD'));
    }

    /**
     * Compare formatted money, ignoring the non breaking space intl inserts.
     */
    protected function assertMoney(string $expected, string $actual): void
    {
        $this->assertSame($expected, preg_replace('/\p{Zs}/u', ' ', $actual));
    }

    public function test_it_does_not_lose_a_cent_to_floating_point_error()
    {
        // 10.10 * 100 is 1009.9999... in binary floating point.
        $this->assertSame('$10.10', Cashier::formatAmount(10.10, 'USD'));
        $this->assertSame('$1.15', Cashier::formatAmount(1.15, 'USD'));
    }

    public function test_it_falls_back_to_the_configured_currency()
    {
        config(['cashier.currency' => 'usd']);

        $this->assertSame('$5.00', Cashier::formatAmount(5, null));
    }

    public function test_it_still_honours_an_explicit_multiplier()
    {
        $this->assertSame('$10.50', Cashier::formatAmount(1050, 'USD', 1));
    }

    public function test_it_uses_a_custom_currency_formatter()
    {
        Cashier::formatCurrencyUsing(fn ($amount, $currency) => "{$currency} {$amount}");

        try {
            $this->assertSame('USD 10.5', Cashier::formatAmount(10.5, 'usd'));
        } finally {
            (fn () => static::$formatCurrencyUsing = null)->call(new Cashier);
        }
    }

    public function test_find_billable_tolerates_a_missing_tap_id()
    {
        $this->assertNull(Cashier::findBillable(null));
        $this->assertNull(Cashier::findBillable(''));
    }

    public function test_the_webhook_url_follows_the_registered_route()
    {
        $this->assertSame('https://localhost/tap/webhook', Cashier::webhookUrl());
    }

    public function test_the_redirect_url_is_absolute()
    {
        $this->assertSame('https://localhost/tap/receipt', Cashier::redirectUrl());
    }

    public function test_the_redirect_url_is_left_alone_when_already_absolute()
    {
        config(['cashier.redirect_url' => 'https://example.test/thanks']);

        $this->assertSame('https://example.test/thanks', Cashier::redirectUrl());
    }

    public function test_the_receipt_link_is_a_usable_url()
    {
        $this->assertSame(
            'https://localhost/tap/receipt?tap_id=chg_TS01A123',
            Cashier::receipt('chg_TS01A123')
        );
    }

    public function test_the_receipt_link_appends_to_an_existing_query_string()
    {
        config(['cashier.redirect_url' => 'https://example.test/thanks?ref=1']);

        $this->assertSame(
            'https://example.test/thanks?ref=1&tap_id=chg_1',
            Cashier::receipt('chg_1')
        );
    }

    public function test_the_support_address_defaults_to_null_instead_of_erroring()
    {
        $this->assertFalse(Cashier::hasSupportAddress());
        $this->assertNull(Cashier::supportAddress());
    }

    public function test_the_app_service_provider_boots_without_a_support_address()
    {
        // The published provider leaves $sendSupportEmailsTo at null, which
        // used to fatal every request during boot.
        (new AppServiceProvider($this->app))->boot();

        $this->assertFalse(Cashier::hasSupportAddress());
    }

    public function test_the_support_address_accepts_null()
    {
        Cashier::sendSupportEmailsTo('help@example.test');
        $this->assertTrue(Cashier::hasSupportAddress());

        Cashier::sendSupportEmailsTo(null);
        $this->assertFalse(Cashier::hasSupportAddress());
    }

    public function test_invoice_data_provides_every_key_the_receipt_views_read()
    {
        $data = Cashier::invoiceDataFor(null);

        foreach (['vendor', 'product', 'street', 'location', 'phone', 'email', 'url', 'primary_color'] as $key) {
            $this->assertArrayHasKey($key, $data);
        }
    }

    public function test_invoice_data_does_not_blank_out_the_vendor_and_product()
    {
        config(['app.name' => 'Acme']);

        $data = Cashier::invoiceDataFor(null);

        $this->assertSame('Acme', $data['vendor']);
        $this->assertSame('Acme', $data['product']);
        $this->assertSame('Acme', Cashier::product());
    }

    public function test_application_details_win_over_the_defaults()
    {
        Cashier::details(['vendor' => 'Asciisd', 'email' => 'billing@asciisd.com']);

        $data = Cashier::invoiceDataFor(null);

        $this->assertSame('Asciisd', $data['vendor']);
        $this->assertSame('billing@asciisd.com', $data['email']);
        $this->assertArrayHasKey('primary_color', $data);
    }
}
