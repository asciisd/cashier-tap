# Webhooks

Tap posts the full object payload (charge, authorize, refund, invoice, or intent) to the `post.url` you supplied on the request. This is the only reliable notification of the final payment state — browser redirects can be lost if the payer closes the tab.

## Behaviour

- Method is `POST`, `Content-Type: application/json`, user agent `Tap-Webhooks/1.0`. **Raw JSON body** — read the raw request, not form fields.
- Expect terminal states, but handle any status: do not assume a post means success.
- If the post cannot be delivered, `post.status` becomes `ERROR`, visible when you retrieve the object. `post.attempt` counts tries.
- The current docs give **no retry policy** and no list of unposted states. The two-retries and terminal-states-only behaviour described in earlier versions of this file is unconfirmed: reconcile with a retrieve call rather than relying on it.
- Requests may also carry a separate `hash` header. It is undocumented; verify `hashstring`.
- The URL must be publicly reachable with a valid (non self-signed) TLS certificate. `localhost` will never work.
- Respond quickly with `2xx`. Do the heavy work asynchronously.

## Verifying the `hashstring` header

Charge, authorize, refund and invoice webhooks carry a `hashstring` header — an HMAC-SHA256 of a canonical string built from the payload, keyed with your **secret API key** (the `sk_test_…` / `sk_live_…` value, i.e. the same value as `TAP_API_KEY`). Reject any request whose computed value does not match.

> `TAP_WEBHOOK_SECRET` must be set to that same secret API key. It is not a separate credential you invent: setting it to a placeholder activates the verification middleware and every genuine webhook is rejected with 403.

Fields used, per object:

| Variable | Object | Source |
| --- | --- | --- |
| `id` | charge / authorize / refund / invoice | `<object>.id` |
| `amount` | all | `<object>.amount`, formatted to the currency's ISO decimals |
| `currency` | all | `<object>.currency` |
| `gateway_reference` | charge / authorize / refund | `reference.gateway` (empty string if absent) |
| `payment_reference` | charge / authorize / refund | `reference.payment` |
| `updated` | invoice | `invoice.updated` |
| `status` | all | `<object>.status` |
| `created` | charge / authorize | `transaction.created` (ms epoch) |
| `created` | refund / invoice | top-level `created` — not `transaction.created`, which these payloads lack (a refund has `transaction.date.created` instead) |

Canonical strings:

```text
charge / authorize / refund:
x_id{id}x_amount{amount}x_currency{currency}x_gateway_reference{gw}x_payment_reference{pay}x_status{status}x_created{created}

invoice:
x_id{id}x_amount{amount}x_currency{currency}x_updated{updated}x_status{status}x_created{created}
```

The amount **must** be formatted to the currency's standard decimals before hashing: 3 for BHD, KWD, OMR, JOD; 2 for AED, QAR, SAR, USD, EUR, GBP, EGP. Use `number_format($amount, $decimals, '.', '')` — **all four arguments**. For 1500 AED the only string that verifies is `1500.00`:

| Call | Result | |
| --- | --- | --- |
| `number_format($a, 2, '.', '')` | `1500.00` | correct |
| `number_format($a, 2)` | `1,500.00` | thousands separator breaks every amount ≥ 1000 |
| `number_format($a)` | `1,500` | separator **and** no decimals |
| no formatting | `1500` | missing decimals; fails at every amount |

The thousands-separator bug is the nasty one — it passes in testing with small amounts and starts rejecting webhooks only once a payment crosses 999.

```php
$decimals = in_array($currency, ['BHD', 'KWD', 'OMR', 'JOD'], true) ? 3 : 2;
$amount = number_format($rawAmount, $decimals, '.', '');

$toBeHashedString = 'x_id'.$id.'x_amount'.$amount.'x_currency'.$currency
    .'x_gateway_reference'.$gatewayReference.'x_payment_reference'.$paymentReference
    .'x_status'.$status.'x_created'.$created;

$expected = hash_hmac('sha256', $toBeHashedString, $secretApiKey);

if (! hash_equals($expected, $postedHashString)) {
    abort(403);
}
```

Use `hash_equals()` rather than `==` to avoid timing attacks.

## Package mapping

`Tap\WebhookSignature::verifyHeader($payload, $headers, $secret)` reads the `hashstring` header, formats the amount with `number_format($payload['amount'], $currency == 'KWD' ? 3 : 2, '.', '')`, branches on `payload['object'] === 'invoice'` when building the canonical string, and throws `Tap\Exception\SignatureVerificationException` on mismatch.

It approximates the algorithm above rather than implementing it. Known deviations in the bundled `asciisd/tap-php` — check them before trusting it for anything other than charge and authorize webhooks:

- **Comparison is loose `==`, not `hash_equals()`** ([WebhookSignature.php:44](vendor/asciisd/tap-php/lib/WebhookSignature.php#L44)). That is timing-variable, and in PHP 8 two distinct hashes that both match `0e[0-9]+` compare numerically equal, so a `0e…` digest accepts any other `0e…` digest.
- **Only `KWD` is special-cased for 3 decimals.** BHD, OMR, and JOD webhooks will not verify with it as-is.
- **`created` is always read from `$payload['transaction']['created']`.** Refunds and invoices carry it at the top level, so `$created` comes out null, the hash mismatches, and the middleware returns 403. Refunds do carry `reference.payment`; invoices do not, and that read is unconditional too. In practice the helper only works for `object: "charge"` and `object: "authorize"`.

If you need invoice or refund webhooks verified, compute the hashstring yourself per the algorithm above instead of calling `verifyHeader()`. Use your own route: the package's `TapWebhookRequest` also requires `transaction.created`, so refund and invoice posts fail validation even with verification off.

**Intent webhooks** have no top-level `amount` or `currency` and Tap documents no hashstring recipe for them. Retrieve the intent, or the charges inside it, from the API before acting. See [intents.md](intents.md).

In `cashier-tap`:

- `Asciisd\Cashier\Http\Middleware\VerifyWebhookSignature` calls `verifyHeader()` and converts failures into a 403 `AccessDeniedHttpException`.
- The middleware is applied to `POST {cashier.path}/webhook` only when `config('cashier.webhook.secret')` (`TAP_WEBHOOK_SECRET`) is set — **always set it in production, to your `sk_…` secret API key**, otherwise the endpoint is unauthenticated. Any other value 403s every webhook.
- `Asciisd\Cashier\Http\Controllers\WebhookController::handleWebhook()` dispatches `WebhookReceived`, then routes to `handle{StudlyObject}` (so `object: "charge"` → `handleCharge`, which dispatches `TapChargeHandled`), then dispatches `WebhookHandled`. Unknown objects fall through to `missingMethod()`.
- Register your own listeners for these events instead of subclassing the controller.
- The webhook route must be excluded from CSRF protection (`validateCsrfTokens(except: ['tap/webhook'])` in `bootstrap/app.php`).
