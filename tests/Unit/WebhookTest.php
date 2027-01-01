<?php

namespace Asciisd\Cashier\Tests\Unit;

use Asciisd\Cashier\Events\TapChargeHandled;
use Asciisd\Cashier\Events\WebhookHandled;
use Asciisd\Cashier\Events\WebhookReceived;
use Asciisd\Cashier\Tests\TestCase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;

class WebhookTest extends TestCase
{
    protected function chargePayload(array $overrides = []): array
    {
        return array_merge([
            'id' => 'chg_TS01A000',
            'object' => 'charge',
            'amount' => '10.500',
            'currency' => 'KWD',
            'status' => 'CAPTURED',
            'reference' => ['gateway' => 'GW1', 'payment' => 'PAY1'],
            'transaction' => ['created' => 1700000000000],
        ], $overrides);
    }

    protected function refundPayload(array $overrides = []): array
    {
        return array_merge([
            'id' => 're_TS01A000',
            'object' => 'refund',
            'amount' => 3,
            'currency' => 'AED',
            'status' => 'REFUNDED',
            'charge_id' => 'chg_TS01A000',
            'created' => '1723481040882',
            'reference' => ['gateway' => 'GW1', 'payment' => 'PAY1'],
            'transaction' => ['date' => ['created' => 1723481040882]],
        ], $overrides);
    }

    protected function invoicePayload(array $overrides = []): array
    {
        return array_merge([
            'id' => 'inv_TS01A000',
            'object' => 'invoice',
            'amount' => 12,
            'currency' => 'KWD',
            'status' => 'PAID',
            'created' => 1690184054897,
            'updated' => 1690184064008,
            'reference' => ['invoice' => 'INV_1', 'order' => 'ORD_1'],
        ], $overrides);
    }

    protected function postSigned(array $payload, string $canonical)
    {
        config(['cashier.webhook.secret' => 'shhh']);

        return $this->withHeader('hashstring', hash_hmac('sha256', $canonical, 'shhh'))
            ->postJson('tap/webhook', $payload);
    }

    public function test_it_handles_a_charge_notification()
    {
        Event::fake();

        $this->postJson('tap/webhook', $this->chargePayload())->assertOk();

        Event::assertDispatched(WebhookReceived::class);
        Event::assertDispatched(TapChargeHandled::class);
        Event::assertDispatched(WebhookHandled::class);
    }

    public function test_it_accepts_a_charge_without_a_gateway_reference()
    {
        // Tap omits reference.gateway for some payment methods; rejecting the
        // call would make Tap retry twice and then give up.
        Event::fake();

        $this->postJson('tap/webhook', $this->chargePayload([
            'reference' => ['payment' => 'PAY1'],
        ]))->assertOk();

        Event::assertDispatched(TapChargeHandled::class);
    }

    public function test_it_accepts_an_invoice_notification()
    {
        Event::fake();

        $this->postJson('tap/webhook', $this->invoicePayload())->assertOk();

        Event::assertDispatched(WebhookHandled::class);
        Event::assertNotDispatched(TapChargeHandled::class);
    }

    public function test_it_accepts_a_refund_notification()
    {
        Event::fake();

        $this->postJson('tap/webhook', $this->refundPayload())->assertOk();

        Event::assertDispatched(WebhookReceived::class);
    }

    #[DataProvider('payloadsWithoutACreationDate')]
    public function test_it_rejects_a_payload_without_its_creation_date(string $builder, array $overrides)
    {
        $this->postJson('tap/webhook', $this->{$builder}($overrides))->assertStatus(422);
    }

    public static function payloadsWithoutACreationDate(): array
    {
        return [
            'charge' => ['chargePayload', ['transaction' => null]],
            'refund' => ['refundPayload', ['created' => null]],
            'invoice' => ['invoicePayload', ['created' => null]],
        ];
    }

    public function test_it_acknowledges_an_unknown_object_type()
    {
        Event::fake();

        $this->postJson('tap/webhook', $this->chargePayload([
            'object' => 'authorize',
        ]))->assertOk();

        Event::assertDispatched(WebhookReceived::class);
        Event::assertNotDispatched(WebhookHandled::class);
    }

    public function test_it_rejects_a_payload_without_an_object_type()
    {
        $this->postJson('tap/webhook', $this->chargePayload(['object' => null]))
            ->assertStatus(422);
    }

    public function test_it_rejects_an_unsigned_call_when_a_secret_is_configured()
    {
        config(['cashier.webhook.secret' => 'shhh']);

        $this->postJson('tap/webhook', $this->chargePayload())->assertForbidden();
    }

    public function test_it_rejects_a_malformed_payload_instead_of_erroring()
    {
        // The hashstring cannot be computed for this payload; that has to come
        // back as a 403 rather than a 500 on a publicly reachable endpoint.
        config(['cashier.webhook.secret' => 'shhh']);

        $this->withHeader('hashstring', 'nonsense')
            ->postJson('tap/webhook', ['object' => 'charge'])
            ->assertForbidden();
    }

    #[DataProvider('signedCharges')]
    public function test_it_accepts_a_signed_charge(string $currency, int|float $amount, string $signedAmount)
    {
        $this->postSigned(
            $this->chargePayload(['currency' => $currency, 'amount' => $amount]),
            'x_idchg_TS01A000x_amount'.$signedAmount.'x_currency'.$currency
                .'x_gateway_referenceGW1x_payment_referencePAY1x_statusCAPTUREDx_created1700000000000',
        )->assertOk();
    }

    public static function signedCharges(): array
    {
        return [
            'KWD' => ['KWD', 10.5, '10.500'],
            'BHD' => ['BHD', 10.5, '10.500'],
            'OMR' => ['OMR', 10.5, '10.500'],
            'JOD' => ['JOD', 10.5, '10.500'],
            'AED' => ['AED', 10.5, '10.50'],
            'no thousands separator' => ['AED', 1500, '1500.00'],
        ];
    }

    public function test_it_signs_a_missing_gateway_reference_as_an_empty_value()
    {
        $this->postSigned(
            $this->chargePayload(['reference' => ['payment' => 'PAY1']]),
            'x_idchg_TS01A000x_amount10.500x_currencyKWDx_gateway_referencex_payment_referencePAY1'
                .'x_statusCAPTUREDx_created1700000000000',
        )->assertOk();
    }

    public function test_it_accepts_a_signed_refund()
    {
        $this->postSigned(
            $this->refundPayload(),
            'x_idre_TS01A000x_amount3.00x_currencyAEDx_gateway_referenceGW1x_payment_referencePAY1'
                .'x_statusREFUNDEDx_created1723481040882',
        )->assertOk();
    }

    public function test_it_accepts_a_signed_invoice()
    {
        $this->postSigned(
            $this->invoicePayload(),
            'x_idinv_TS01A000x_amount12.000x_currencyKWDx_updated1690184064008x_statusPAIDx_created1690184054897',
        )->assertOk();
    }

    #[DataProvider('payloadBuilders')]
    public function test_it_rejects_a_wrong_signature(string $builder)
    {
        $this->postSigned($this->{$builder}(), 'something else entirely')->assertForbidden();
    }

    public static function payloadBuilders(): array
    {
        return [
            'charge' => ['chargePayload'],
            'refund' => ['refundPayload'],
            'invoice' => ['invoicePayload'],
        ];
    }

    public function test_it_rejects_a_payload_changed_after_signing()
    {
        $this->postSigned(
            $this->invoicePayload(['amount' => 1]),
            'x_idinv_TS01A000x_amount12.000x_currencyKWDx_updated1690184064008x_statusPAIDx_created1690184054897',
        )->assertForbidden();
    }
}
