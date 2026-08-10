<?php

namespace Asciisd\Cashier\Tests\Unit;

use Asciisd\Cashier\Events\TapChargeHandled;
use Asciisd\Cashier\Events\WebhookHandled;
use Asciisd\Cashier\Events\WebhookReceived;
use Asciisd\Cashier\Tests\TestCase;
use Illuminate\Support\Facades\Event;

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

    public function test_it_accepts_an_invoice_notification_without_references()
    {
        Event::fake();

        $this->postJson('tap/webhook', $this->chargePayload([
            'id' => 'inv_TS01A000',
            'object' => 'invoice',
            'reference' => null,
        ]))->assertOk();

        Event::assertDispatched(WebhookHandled::class);
        Event::assertNotDispatched(TapChargeHandled::class);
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
}
