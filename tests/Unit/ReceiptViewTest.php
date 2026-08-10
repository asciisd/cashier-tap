<?php

namespace Asciisd\Cashier\Tests\Unit;

use Asciisd\Cashier\Cashier;
use Asciisd\Cashier\Payment;
use Asciisd\Cashier\Tests\TestCase;
use Tap\TapObject;

class ReceiptViewTest extends TestCase
{
    protected function tearDown(): void
    {
        Cashier::details([]);

        parent::tearDown();
    }

    protected function payment(): Payment
    {
        return new Payment(TapObject::constructFrom([
            'id' => 'chg_TS01A000',
            'object' => 'charge',
            'amount' => 10.5,
            'currency' => 'KWD',
            'status' => 'CAPTURED',
            'receipt' => ['id' => 'R1'],
            'card' => ['last_four' => '1118'],
            'source' => ['payment_method' => 'VISA'],
            'transaction' => ['created' => 1700000000000],
        ]));
    }

    public function test_the_receipt_renders_without_application_details()
    {
        // Every variable the view reads has to be supplied by invoiceDataFor,
        // and the view may not depend on a "home" route the host app may not have.
        $html = view('cashier::receipt', [
            'payment' => $this->payment(),
        ] + Cashier::invoiceDataFor(null))->render();

        $this->assertStringContainsString('Receipt #R1', $html);
        $this->assertStringContainsString('tap/receipt?tap_id=chg_TS01A000', $html);
    }

    public function test_the_receipt_renders_with_application_details()
    {
        Cashier::details([
            'vendor' => 'Asciisd',
            'email' => 'billing@asciisd.test',
            'phone' => '555',
            'url' => 'https://asciisd.test',
            'primary_color' => '#000000',
        ]);

        $html = view('cashier::receipt', [
            'payment' => $this->payment(),
        ] + Cashier::invoiceDataFor(null))->render();

        $this->assertStringContainsString('Receipt from <span dir="ltr">Asciisd</span>', $html);
        $this->assertStringContainsString('billing@asciisd.test', $html);
        $this->assertStringContainsString('https://asciisd.test', $html);
    }

    public function test_the_pdf_receipt_renders_without_application_details_or_an_owner()
    {
        // The charge has no matching billable, so $owner is null, and it has
        // no reference object either.
        $html = $this->payment()->view([])->render();

        $this->assertStringContainsString('R1', $html);
        $this->assertStringContainsString('chg_TS01A000', $html);
    }

    public function test_the_pdf_receipt_shows_the_merchant_reference_when_present()
    {
        $payment = new Payment(TapObject::constructFrom([
            'id' => 'chg_TS01A000',
            'object' => 'charge',
            'amount' => 10.5,
            'currency' => 'KWD',
            'status' => 'CAPTURED',
            'reference' => ['transaction' => 'txn_9'],
            'transaction' => ['created' => 1700000000000],
        ]));

        $this->assertSame('txn_9', $payment->reference());
        $this->assertStringContainsString('txn_9', $payment->view([])->render());
    }
}
