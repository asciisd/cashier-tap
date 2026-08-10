<?php

namespace Asciisd\Cashier\Tests\Unit;

use Asciisd\Cashier\Http\Controllers\ReceiptController;
use Asciisd\Cashier\Http\Controllers\WebhookController;
use Asciisd\Cashier\Http\Middleware\VerifyWebhookSignature;
use Asciisd\Cashier\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class RouteRegistrationTest extends TestCase
{
    public function test_it_registers_the_receipt_route()
    {
        $route = Route::getRoutes()->getByName('cashier.receipt');

        $this->assertNotNull($route);
        $this->assertSame('tap/receipt', $route->uri());
        $this->assertSame(ReceiptController::class.'@show', $route->getAction('controller'));
        $this->assertContains('web', $route->gatherMiddleware());
    }

    public function test_it_registers_the_webhook_route()
    {
        $route = Route::getRoutes()->getByName('cashier.webhook');

        $this->assertNotNull($route);
        $this->assertSame('tap/webhook', $route->uri());
        $this->assertSame(WebhookController::class.'@handleWebhook', $route->getAction('controller'));
    }

    public function test_it_applies_the_signature_middleware_when_a_webhook_secret_is_configured()
    {
        config(['cashier.webhook.secret' => 'secret']);

        $this->assertSame(
            [VerifyWebhookSignature::class],
            WebhookController::middleware()
        );
    }

    public function test_it_skips_the_signature_middleware_without_a_webhook_secret()
    {
        config(['cashier.webhook.secret' => null]);

        $this->assertSame([], WebhookController::middleware());
    }
}
