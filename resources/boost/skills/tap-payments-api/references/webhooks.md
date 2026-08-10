# Webhooks

Tap posts the full object payload (charge, authorize, refund, or invoice) to the `post.url` you supplied on the request. This is the only reliable notification of the final payment state — browser redirects can be lost if the payer closes the tab.

## Behaviour

- Method is `POST`, `Content-Type: application/json`, user agent `Tap-Webhooks/1.0`. **Raw JSON body** — read the raw request, not form fields.
- Tap posts only for terminal states. `INITIATED` and `ABANDONED` are never posted; the charge's `post.status` stays `PENDING`.
- If your endpoint is unreachable Tap retries twice more, then sets `post.status` to `ERROR`. The status is visible in the charge/invoice response.
- The URL must be publicly reachable with a valid (non self-signed) TLS certificate. `localhost` will never work.
- Respond quickly with `2xx`. Do the heavy work asynchronously.

## Verifying the `hashstring` header

Every webhook carries a `hashstring` header — an HMAC-SHA256 of a canonical string built from the payload, keyed with your **secret API key**. Reject any request whose computed value does not match.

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
| `created` | charge / authorize | `transaction.created`; for refund/invoice use `created` |

Canonical strings:

```text
charge / authorize / refund:
x_id{id}x_amount{amount}x_currency{currency}x_gateway_reference{gw}x_payment_reference{pay}x_status{status}x_created{created}

invoice:
x_id{id}x_amount{amount}x_currency{currency}x_updated{updated}x_status{status}x_created{created}
```

The amount **must** be rounded to the currency's standard decimals before hashing: 3 for BHD, KWD, OMR, JOD; 2 for AED, QAR, SAR, USD, EUR, GBP, EGP.

```php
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

`Tap\WebhookSignature::verifyHeader($payload, $headers, $secret)` implements exactly the above: it reads the `hashstring` header, formats the amount with `number_format($amount, $currency === 'KWD' ? 3 : 2)`, branches on `payload['object'] === 'invoice'`, and throws `Tap\Exception\SignatureVerificationException` on mismatch.

> Note: that helper only special-cases `KWD` for 3 decimals. BHD, OMR, and JOD webhooks will not verify with it as-is.

In `cashier-tap`:

- `Asciisd\Cashier\Http\Middleware\VerifyWebhookSignature` calls `verifyHeader()` and converts failures into a 403 `AccessDeniedHttpException`.
- The middleware is applied to `POST {cashier.path}/webhook` only when `config('cashier.webhook.secret')` (`TAP_WEBHOOK_SECRET`) is set — **always set it in production**, otherwise the endpoint is unauthenticated.
- `Asciisd\Cashier\Http\Controllers\WebhookController::handleWebhook()` dispatches `WebhookReceived`, then routes to `handle{StudlyObject}` (so `object: "charge"` → `handleCharge`, which dispatches `TapChargeHandled`), then dispatches `WebhookHandled`. Unknown objects fall through to `missingMethod()`.
- Register your own listeners for these events instead of subclassing the controller.
- The webhook route must be excluded from CSRF protection (`validateCsrfTokens(except: ['tap/webhook'])` in `bootstrap/app.php`).
