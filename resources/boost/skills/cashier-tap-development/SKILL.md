---
name: cashier-tap-development
description: Build Tap Payments billing flows in Laravel with asciisd/cashier-tap, including billable models, charges, refunds, hosted invoices, 3D Secure redirects, receipts, and webhook handling.
---

# Cashier Tap Development

## When to use this skill

Use this skill when working on a Laravel application that uses `asciisd/cashier-tap`: adding billing to a model, creating charges or refunds, generating Tap invoices, rendering receipts, handling Tap webhooks, or debugging `tap_id` / payment status issues.

## Package overview

Cashier Tap wraps the `asciisd/tap-php` SDK. Everything is exposed through the `Asciisd\Cashier\Billable` trait on your billable model, the `Asciisd\Cashier\Payment` value object, and the `Asciisd\Cashier\Cashier` static helper (globally aliased as `\Cashier`).

Requirements: PHP 8.3+, Laravel 11/12/13, `ext-intl`.

For the underlying Tap REST API — raw endpoints, request/response fields, statuses, response codes, webhook hashstring verification, and sandbox test data — use the `tap-payments-api` skill.

## Setup

1. `composer require asciisd/cashier-tap`
2. `php artisan cashier:install` — publishes `config/cashier.php`, the views, and `App\Providers\CashierServiceProvider`, and registers that provider in `bootstrap/providers.php`.
3. `php artisan cashier:publish` — publishes the receipt images to `public/vendor/cashier`.
4. `php artisan migrate`
5. Add to `.env`:

```dotenv
TAP_API_KEY=sk_test_xxx
TAP_WEBHOOK_SECRET=sk_test_xxx # same value as TAP_API_KEY — Tap signs with the secret API key
CASHIER_CURRENCY=KWD
CASHIER_CURRENCY_LOCALE=en
CASHIER_PATH=tap
CASHIER_REDIRECT_URL=/tap/receipt
CASHIER_PAPER=letter
CASHIER_LOGGER=
CASHIER_PAYMENT_NOTIFICATION=
```

Use `sk_test_*` keys in non-production environments. Never hardcode or commit a live secret key.

## Billable model

```php
use Asciisd\Cashier\Billable;
use Asciisd\Cashier\Contracts\Billable as BillableContract;

class User extends Authenticatable implements BillableContract
{
    use Billable;
}
```

The contract requires `tapOptions()`, `tapCustomerFields()`, `tapId()`, `tapEmail()`, `tapPhone()`, `tapFirstName()`, and `tapLastName()`. The trait supplies working defaults backed by the `first_name`, `last_name`, `email`, `phone`, and `phone_code` columns — override them only when your schema differs.

If the billable model is not `App\Models\User`, register it:

```php
Cashier::useCustomerModel(Customer::class);
```

## Customers

```php
$user->createOrGetTapCustomer();          // safest entry point
$user->createAsTapCustomer($options);     // throws CustomerAlreadyCreated if tap_id exists
$user->asTapCustomer();                   // throws InvalidCustomer if tap_id is missing
$user->updateTapCustomer(['first_name' => 'Amr']);
$user->hasTapId();
$user->tapId();
$user->applyCoupon('WELCOME10');          // stored in Tap customer metadata
```

`createAsTapCustomer()` persists `tap_id` on the model, so do not assign it yourself.

## Charges

`charge()` takes the amount in **major units** (`10` = 10 KWD, and fractions such as `10.5` are kept), a Tap source id, and optional Tap payload overrides. It auto-creates the customer, sets `redirect.url` from `Cashier::redirectUrl()`, generates a UUID `reference.transaction`, attaches `post.url` from `Cashier::webhookUrl()` when `TAP_WEBHOOK_SECRET` is set, and then calls `Payment::validate()`.

Anything in `$options` wins over those defaults, so you can supply your own `reference` (including `reference.idempotent`), `redirect`, `post`, `description` or `metadata`. Only `amount`, `source` and `customer` are always derived from the arguments and the billable model.

Common source ids: `src_kw.knet`, `src_card`, `src_all`. BNPL: `src_tabby.installement`, `src_tamara`, `src_deema` (KWD only).

```php
use Asciisd\Cashier\Exceptions\PaymentActionRequired;
use Asciisd\Cashier\Exceptions\PaymentFailure;

try {
    $payment = $user->charge(10, 'src_kw.knet');

    return redirect(Cashier::receipt($payment->id));
} catch (PaymentActionRequired $exception) {
    // KNET and 3D Secure flows land here — send the customer to Tap.
    return redirect($exception->payment->actionUrl());
} catch (PaymentFailure $exception) {
    return back()->withErrors($exception->getMessage());
}
```

Both exceptions extend `Asciisd\Cashier\Exceptions\IncompletePayment` and expose the `Payment` via `$exception->payment`. Treat `PaymentActionRequired` as the normal path for redirect-based methods, not as an error.

Refunds:

```php
$user->refund($chargeId, [
    'amount' => 10,
    'currency' => 'KWD',
    'reason' => 'requested_by_customer',
]);
```

Tap requires `amount`, `currency` and `reason`; the package fills in none of them.

Subscription renewals on a saved card are merchant-initiated charges: you store `card.id`, `customer.id` and `payment_agreement.id` from the first payment, then create a fresh token per renewal. Follow "Recurring and merchant-initiated charges" in the `tap-payments-api` skill's `references/cards-and-tokens.md`.

## Payments

`Payment` wraps `Tap\Charge` and proxies unknown property reads to it, so `$payment->status`, `$payment->id`, and `$payment->transaction` all work.

```php
$payment->isSucceeded();     // status CAPTURED
$payment->requiresAction();  // status INITIATED
$payment->isFailure();       // ABANDONED, CANCELLED, FAILED, DECLINED, ...
$payment->isCancelled();
$payment->status();
$payment->amount();          // formatted; KWD is formatted with 3 decimals
$payment->rawAmount();
$payment->receiptNo();
$payment->reference();     // reference.invoice / transaction / order, falling back to the charge id
$payment->currency();
$payment->last4();
$payment->paymentMethod();
$payment->actionUrl();
$payment->date($timezone);   // Carbon
$payment->owner();           // Billable resolved from the charge's customer id
$payment->asTapCharge();
```

Never compare raw status strings in application code — use the predicate methods so new Tap statuses stay centralized.

PDF receipts come from the `Downloadable` trait:

```php
return $payment->download(Cashier::invoiceDataFor($payment->owner()));
```

## Invoices

```php
User::tapInvoices(25);                                  // list hosted invoices
$user->createTapInvoice(50, $tradingAccount, 'KWD');    // hosted invoice, 10 day expiry
```

## Routes and webhooks

The service provider registers two routes under the `cashier.path` prefix (default `tap`):

| Method | URI            | Name              |
| ------ | -------------- | ----------------- |
| GET    | `/tap/receipt` | `cashier.receipt` |
| POST   | `/tap/webhook` | `cashier.webhook` |

Set `TAP_WEBHOOK_SECRET` **to your `sk_…` secret API key** to enable `VerifyWebhookSignature` on the webhook route; without it the webhook is unauthenticated, so it should always be set in production. It is not a separate credential — any other value makes every genuine webhook fail signature verification and 403. Even with the right secret, the bundled route rejects **invoice and refund** webhooks, and charges in BHD, OMR or JOD; see `references/webhooks.md` in the `tap-payments-api` skill. `createTapInvoice()` points `post.url` at that route, so pass your own `post` in `$options` if you need invoice notifications. The webhook controller dispatches events rather than requiring you to subclass it:

```php
use Asciisd\Cashier\Events\TapChargeHandled;

class RecordTapCharge
{
    public function handle(TapChargeHandled $event): void
    {
        $payload = $event->request->all();
    }
}
```

Events: `WebhookReceived` (every call), `WebhookHandled` (after a handled call), `TapChargeHandled` (charge objects), `TapReceiptSeen` (receipt page viewed).

Set `CASHIER_PAYMENT_NOTIFICATION` to a notification class to notify users when an invoice needs extra payment verification.

To register the routes yourself, call `Cashier::ignoreRoutes()` in a service provider's `register()` method. Use `Cashier::ignoreMigrations()` to take over the migrations.

## Branding receipts

`php artisan cashier:install` publishes `App\Providers\CashierServiceProvider`, which extends `Asciisd\Cashier\Providers\AppServiceProvider`. Fill in `$details`, `$developers`, and `$sendSupportEmailsTo` there; `Cashier::invoiceDataFor($billable)` merges those values into the receipt views.

## Gotchas

- `Cashier::formatAmount()` takes **major** units and derives the minor-unit multiplier from the currency, so three decimal currencies (KWD, BHD, OMR, JOD) format correctly without a manual multiplier. Pass a third argument only to override it.
- `Cashier::findBillable()` looks up `tap_id` on the configured customer model, so that column must be indexed and populated.
- The receipt route only requires a `tap_id` query parameter so that Tap can redirect guests back to it. An authenticated visitor may only view their own charges, but do not surface receipt URLs where a guessable id would leak billing data.
- Feature tests hit the Tap sandbox. Keep `TAP_API_KEY` on a `sk_test_` key; `Asciisd\Cashier\Tests\TestCase` refuses to boot otherwise.
