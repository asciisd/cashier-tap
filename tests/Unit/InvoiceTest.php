<?php

namespace Asciisd\Cashier\Tests\Unit;

use Asciisd\Cashier\Tests\Fixtures\User;
use Asciisd\Cashier\Tests\TestCase;
use Illuminate\Support\Carbon;
use Tap\ApiRequestor;
use Tap\HttpClient\ClientInterface;

class InvoiceTest extends TestCase
{
    /**
     * The parameters of the last request sent to Tap.
     */
    public array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        // The SDK only accepts keys that are 32 characters long.
        config(['cashier.secret' => str_pad('sk_test_', 32, 'x')]);

        Carbon::setTestNow('2027-01-02 12:00:00');

        ApiRequestor::setHttpClient(new class($this) implements ClientInterface
        {
            public function __construct(private InvoiceTest $test)
            {
            }

            public function request($method, $absUrl, $headers, $params, $hasFile): array
            {
                $this->test->sent = $params;

                return ['{"id":"inv_test","object":"invoice"}', 200, []];
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_an_invoice_is_due_shortly_after_it_is_created()
    {
        $this->user()->createTapInvoice(10.5, 'ACC-1', 'KWD');

        // Tap rejects a due date that has passed by the time it reads it.
        $this->assertEquals(now()->addMinutes(5)->getTimestampMs(), $this->sent['due']);
        $this->assertEquals(now()->addDays(10)->getTimestampMs(), $this->sent['expiry']);
    }

    public function test_the_due_date_can_be_overridden()
    {
        $due = now()->addWeek()->getTimestampMs();

        $this->user()->createTapInvoice(10.5, 'ACC-1', 'KWD', ['due' => $due]);

        $this->assertSame($due, $this->sent['due']);
    }

    protected function user(): User
    {
        return (new User)->forceFill(['tap_id' => 'cus_test']);
    }
}
