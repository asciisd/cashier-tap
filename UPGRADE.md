# Upgrade Guide

## Upgrading to 4.0 from 3.x

Cashier Tap 4.0 is a maintenance release that tightens types across the public API,
fixes three-decimal currency handling, and hardens the webhook and receipt endpoints.

Update your constraint:

```json
"asciisd/cashier-tap": "^4.0"
```

Applications on `^3.0` are unaffected until they make this change.

### Republish the configuration

The `webhook.tolerance` option has been removed. It was passed as a fourth argument to
`Tap\WebhookSignature::verifyHeader()`, which only ever accepted three, so it was silently
discarded. Tap's hashstring signature contains no signed send-time, so there is no clock
drift to check.

Remove the key from `config/cashier.php` and drop `TAP_WEBHOOK_TOLERANCE` from your `.env`.

Set `TAP_WEBHOOK_SECRET` to the same value as `TAP_API_KEY` — Tap signs notifications with
your secret API key.

### Amounts are now floats

`Payment::rawAmount()` returns `float` instead of `int`. Tap reports amounts in major
units, and three-decimal currencies such as KWD, BHD, OMR and JOD carry fractions that
were previously truncated.

```php
// Before — a 10.500 KWD charge returned 10
$payment->rawAmount();

// After
$payment->rawAmount(); // 10.5
```

Update any typed properties, return types or strict comparisons that assumed an integer.

`Cashier::formatAmount()` now derives its multiplier from the currency's subunit rather
than defaulting to `100`, and its third parameter was renamed from `$multiply_by` to
`$multiplyBy`. If you call it with named arguments, update the name. If you were passing
`1000` manually for KWD, you can drop the argument.

```php
// Before
Cashier::formatAmount($amount, 'KWD', 1000);

// After
Cashier::formatAmount($amount, 'KWD');
```

### Billable lookups return Model

`Cashier::findBillable()` and `Payment::owner()` now return `?Illuminate\Database\Eloquent\Model`
instead of `?Asciisd\Cashier\Contracts\Billable`. The returned object is unchanged at
runtime; only the declared type moved. Update type hints that named `Billable`.

### WebhookController extension points changed

If you extend `WebhookController`, review your overrides:

| Method | Change |
| --- | --- |
| `missingMethod($parameters = [])` | now `missingMethod(TapWebhookRequest $request)` |
| `successMethod($parameters = [])` | now `successMethod()` |
| `handleInvoicePaymentActionRequired(array $payload)` | removed |

The payment notification configured by `cashier.payment_notification` is now dispatched
from `handleCharge()` whenever the charge status is `INITIATED`.

Verbose `logger()` calls were removed from the webhook path, the request class and the
signature middleware. If you relied on those log lines, listen for the `WebhookReceived`
event instead.

### Webhook signature middleware rejects unconfigured secrets

`VerifyWebhookSignature` now throws a 403 when `cashier.webhook.secret` is empty, rather
than verifying against `null`. Malformed payloads also return 403 instead of surfacing a
500 from the public endpoint. Make sure `TAP_WEBHOOK_SECRET` is set in every environment
that receives webhooks.

### Webhook payload validation

`TapWebhookRequest` now requires `object`, and validates `amount` as numeric. Invoice
notifications no longer require `reference.payment`, and `reference.gateway` is optional
for payment methods that omit it.

Releases after 4.0.0 also accept refund and invoice notifications: their creation date is read from the
top-level `created`, where Tap sends it, instead of `transaction.created`. Signatures are
computed by the package rather than `Tap\WebhookSignature`, which rejected refunds,
invoices, and charges in BHD, OMR and JOD.

Refunds dispatch `WebhookReceived` only. Listen for it and check `object` to react to them.

### Receipts are scoped to their owner

`ReceiptController` throws a 403 when an authenticated user opens a receipt belonging to a
different customer. Unauthenticated visitors are still allowed through, because Tap
redirects guests back with only the charge ID.

If you have admin or support tooling that views customer receipts through this route,
point it at your own controller.

### Charge defaults are now overridable

`$options` passed to `charge()` now takes precedence over the package defaults for
`currency`, `reference`, `redirect` and `post`. Only `amount`, `source` and `customer` are
still derived from the arguments and the billable model. You can now supply your own
`reference.idempotent` or redirect URL.

`reference.transaction` changed from `rand()` to a UUID string. If you reconcile against a
numeric transaction reference, update that logic or pass your own `reference`.

### Webhook and redirect URLs respect cashier.path

The webhook URL sent to Tap is now built from the `cashier.webhook` named route, falling
back to `cashier.path`, instead of a hardcoded `/tap/webhook`. If you changed
`CASHIER_PATH`, Tap will now post to the correct path — update the endpoint registered in
your Tap dashboard to match.

### Invoice currency default

`createTapInvoice()` no longer defaults `$currency` to `'KWD'`. It now falls back to the
billable model's `preferredCurrency()`. Pass the currency explicitly if you relied on the
old default.

The invoice `post` URL is now only sent when a webhook secret is configured, matching
`charge()`.

### Other changes

- `applyCoupon()` merges into existing customer metadata instead of replacing it, so a
  stored `default_payment_method` survives. It no longer calls `assertCustomerExists()`.
- `Cashier::supportAddress()` returns `?string`, and `$sendsSupportEmailsTo` defaults to
  `null` instead of being an uninitialized typed property.
- `Payment::date()` accepts `?string $timezone`. Passing a `DateTimeZone` now fails.
- `Payment::receiptNo()`, `status()` and `currency()` return `null` when Tap has not yet
  populated that part of the charge, instead of raising an error.
- `Payment::reference()` was added, and the bundled PDF receipt uses it.
- PDF filenames are sanitized before being placed in the `Content-Disposition` header.
- `Cashier::invoiceDataFor()` falls back to `config('app.name')` and always supplies
  `email`, `url` and `primary_color`, so the bundled views never hit an undefined variable.
- The bundled receipt view no longer requires your application to define a `home` route.
- `InstallCommand` and `PublishCommand` return exit codes, and installation fails cleanly
  when the service provider was not published.
