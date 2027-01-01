## Cashier Tap

`asciisd/cashier-tap` provides an expressive, fluent interface to [Tap Payments](https://tap.company) for Laravel applications. It handles customer creation, one-off charges, refunds, hosted invoices, 3D Secure redirects, receipts (HTML + PDF), and webhook verification.

- Namespace: `Asciisd\Cashier`. The `Cashier` class is aliased globally as `\Cashier`.
- Config file: `config/cashier.php` (publish with `php artisan vendor:publish --tag=cashier-config`).
- Requires `TAP_API_KEY` in `.env`. Use `sk_test_*` keys for sandbox work; never commit live keys.
- Amounts are passed as major units (e.g. `10` = 10 KWD), not cents. Only `Cashier::formatAmount()` deals with minor units.

### Setup

Add the `Billable` trait and implement the `Billable` contract on the billable model. The contract keeps the customer field accessors explicit.

@verbatim
<code-snippet name="Billable model" lang="php">
use Asciisd\Cashier\Billable;
use Asciisd\Cashier\Contracts\Billable as BillableContract;

class User extends Authenticatable implements BillableContract
{
    use Billable;
}
</code-snippet>
@endverbatim

The package ships migrations that add `first_name`, `last_name`, `phone`, `phone_code`, `tap_id`, `card_brand`, `card_last_four`, and `trial_ends_at` to the billable table. Run `php artisan migrate` after `php artisan cashier:install`.

### Features

- Customers: create and retrieve the Tap customer for a model. `createAsTapCustomer()` throws `CustomerAlreadyCreated` when `tap_id` is already set, so prefer `createOrGetTapCustomer()` when the state is unknown.

@verbatim
<code-snippet name="Managing Tap customers" lang="php">
$user->createOrGetTapCustomer();

$user->hasTapId();          // bool
$user->tapId();             // ?string
$user->asTapCustomer();     // Tap\Customer, throws InvalidCustomer when no tap_id
$user->updateTapCustomer(['first_name' => 'Amr']);
</code-snippet>
@endverbatim

- Charges: `charge()` creates the customer if needed, then calls `validate()` on the resulting `Payment`. Always wrap it in a try/catch — Tap redirects the customer for KNET and 3D Secure card flows. Supported source ids include `src_kw.knet`, `src_card`, and `src_all`.

@verbatim
<code-snippet name="Charging a customer" lang="php">
use Asciisd\Cashier\Exceptions\PaymentActionRequired;
use Asciisd\Cashier\Exceptions\PaymentFailure;

try {
    $payment = $user->charge(10, 'src_kw.knet');
} catch (PaymentActionRequired $exception) {
    return redirect($exception->payment->actionUrl());
} catch (PaymentFailure $exception) {
    return back()->withErrors($exception->getMessage());
}
</code-snippet>
@endverbatim

- Refunds: `refund()` returns the raw `Tap\Refund` object. Tap requires `amount`, `currency` and `reason`, and the package fills in none of them.

@verbatim
<code-snippet name="Refunding a charge" lang="php">
$user->refund($chargeId, [
    'amount' => 10,
    'currency' => 'KWD',
    'reason' => 'requested_by_customer',
]);
</code-snippet>
@endverbatim

- Invoices: `$user->createTapInvoice($amount, $tradingAccount, 'KWD')` creates a hosted Tap invoice; `User::tapInvoices($limit)` lists them.
- Payment inspection: the `Payment` object wraps `Tap\Charge` and proxies unknown properties to it.

@verbatim
<code-snippet name="Inspecting a payment" lang="php">
$payment->isSucceeded();
$payment->isFailure();
$payment->requiresAction();
$payment->amount();      // formatted, currency aware (KWD uses 3 decimals)
$payment->rawAmount();
$payment->receiptNo();
$payment->owner();       // the Billable model, resolved via tap_id
$payment->download($data); // PDF receipt response
</code-snippet>
@endverbatim

- Receipts: `Cashier::receipt($tapId)` builds the receipt URL. The package registers `GET {cashier.path}/receipt` (`cashier.receipt`) and `POST {cashier.path}/webhook` (`cashier.webhook`).

### Webhooks

Set `TAP_WEBHOOK_SECRET` to enable `VerifyWebhookSignature` on the webhook route. Do not add your own signature checks. React to payments by listening for the package events rather than overriding the controller:

@verbatim
<code-snippet name="Listening for Tap webhooks" lang="php">
use Asciisd\Cashier\Events\TapChargeHandled;

class RecordTapCharge
{
    public function handle(TapChargeHandled $event): void
    {
        $payload = $event->request->all();
    }
}
</code-snippet>
@endverbatim

Available events: `WebhookReceived`, `WebhookHandled`, `TapChargeHandled`, `TapReceiptSeen`.

### Conventions

- Never call the `Tap\*` SDK classes directly from application code; go through the `Billable` methods so API options and the customer id are applied consistently.
- Pass API options with `$user->tapOptions()` or `Cashier::tapOptions()` when a raw SDK call is unavoidable.
- Register invoice/receipt branding by extending `Asciisd\Cashier\Providers\AppServiceProvider` (published as `App\Providers\CashierServiceProvider` by `php artisan cashier:install`) and populating `$details`, `$developers`, and `$sendSupportEmailsTo`.
- Call `Cashier::useCustomerModel(User::class)` when the billable model is not `App\Models\User`.
- Use `Cashier::ignoreRoutes()` / `Cashier::ignoreMigrations()` in a service provider's `register()` method to opt out of the package defaults.
