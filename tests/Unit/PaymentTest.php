<?php

namespace Asciisd\Cashier\Tests\Unit;

use Asciisd\Cashier\Exceptions\PaymentActionRequired;
use Asciisd\Cashier\Exceptions\PaymentFailure;
use Asciisd\Cashier\Payment;
use Asciisd\Cashier\Tests\TestCase;
use Tap\TapObject;

class PaymentTest extends TestCase
{
    public function test_it_keeps_the_fraction_of_a_three_decimal_amount()
    {
        $payment = $this->payment(['amount' => 10.5, 'currency' => 'KWD']);

        $this->assertSame(10.5, $payment->rawAmount());
        $this->assertSame('10.500', preg_replace('/[^\d.]/u', '', $payment->amount()));
    }

    public function test_it_formats_two_decimal_amounts()
    {
        $payment = $this->payment(['amount' => 10.5, 'currency' => 'USD']);

        $this->assertSame('$10.50', $payment->amount());
    }

    public function test_it_reports_the_charge_status()
    {
        $this->assertTrue($this->payment(['status' => 'CAPTURED'])->isSucceeded());
        $this->assertTrue($this->payment(['status' => 'INITIATED'])->requiresAction());
        $this->assertTrue($this->payment(['status' => 'DECLINED'])->isFailure());
        $this->assertTrue($this->payment(['status' => 'CANCELLED'])->isCancelled());
    }

    public function test_it_survives_a_charge_without_a_status()
    {
        $payment = $this->payment(['status' => null]);

        $this->assertNull($payment->status());
        $this->assertFalse($payment->isSucceeded());
        $this->assertFalse($payment->isFailure());
        $this->assertFalse($payment->requiresAction());
        $this->assertStringEndsWith('/unknown.png', $payment->statusIcon());
    }

    public function test_it_validates_the_charge()
    {
        $this->expectException(PaymentFailure::class);

        $this->payment(['status' => 'DECLINED'])->validate();
    }

    public function test_it_requires_an_action_for_an_initiated_charge()
    {
        $this->expectException(PaymentActionRequired::class);

        $this->payment(['status' => 'INITIATED'])->validate();
    }

    public function test_it_returns_no_receipt_number_before_capture()
    {
        $this->assertNull($this->payment(['status' => 'INITIATED'])->receiptNo());

        $this->assertSame('R1', $this->payment([
            'status' => 'CAPTURED', 'receipt' => ['id' => 'R1'],
        ])->receiptNo());
    }

    public function test_it_falls_back_to_now_when_the_charge_has_no_transaction()
    {
        $payment = $this->payment(['status' => 'INITIATED']);

        $this->assertEqualsWithDelta(now()->timestamp, $payment->date()->timestamp, 5);
    }

    public function test_it_reads_the_transaction_date()
    {
        $payment = $this->payment(['transaction' => ['created' => 1700000000000]]);

        $this->assertSame(1700000000, $payment->date()->timestamp);
    }

    public function test_it_has_no_owner_when_the_charge_has_no_customer()
    {
        $this->assertNull($this->payment(['status' => 'CAPTURED'])->owner());
    }

    protected function payment(array $charge = []): Payment
    {
        return new Payment(TapObject::constructFrom(array_merge([
            'id' => 'chg_TS01A000',
            'object' => 'charge',
            'amount' => 10,
            'currency' => 'USD',
            'status' => 'CAPTURED',
        ], $charge)));
    }
}
