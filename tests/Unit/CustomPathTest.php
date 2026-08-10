<?php

namespace Asciisd\Cashier\Tests\Unit;

use Asciisd\Cashier\Cashier;
use Asciisd\Cashier\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class CustomPathTest extends TestCase
{
    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('cashier.path', 'billing');
        $app['config']->set('cashier.redirect_url', '/billing/receipt');
    }

    public function test_the_routes_follow_the_configured_path()
    {
        $this->assertSame('billing/webhook', Route::getRoutes()->getByName('cashier.webhook')->uri());
        $this->assertSame('billing/receipt', Route::getRoutes()->getByName('cashier.receipt')->uri());
    }

    public function test_the_webhook_url_follows_the_configured_path()
    {
        // The post URL used to be hardcoded to /tap/webhook, so customising
        // the path pointed Tap at a route that did not exist.
        $this->assertSame('https://localhost/billing/webhook', Cashier::webhookUrl());
    }

    public function test_the_redirect_url_follows_the_configured_path()
    {
        $this->assertSame('https://localhost/billing/receipt', Cashier::redirectUrl());
    }
}
