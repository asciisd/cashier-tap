# Authorize and Refunds

## Authorize — `https://api.tap.company/v2/authorize`

Reserves funds without capturing them. Ids look like `auth_...`.

The Authorize reference says **credit cards only**, but the KNET guide says KNET "supports authorization now" without documenting a request. The docs conflict, so confirm KNET authorize with Tap before building on it. Deema does not support authorize.

| Operation | Method / path |
| --- | --- |
| Create an authorize | `POST /v2/authorize` |
| Update an authorize | `PUT /v2/authorize/{authorize_id}` |
| Retrieve an authorize | `GET /v2/authorize/{authorize_id}` |
| Void an authorize | `POST /v2/authorize/{authorize_id}/void` |
| List authorizes | `POST /v2/authorize/list` |
| Download authorizes (CSV) | `POST /v2/authorize/download` |

### Allowed `source.id`

`token_id`, `authorize_id`, `src_card`, `src_all`. If the source is a token created from a saved card, the linked `customer.id` is mandatory.

### Auto capture / void

```json
"auto": { "type": "VOID", "time": 100 }
```

`type` is `CAPTURE` or `VOID`; `time` is in hours, minimum 1, maximum 168 (**720 for Visa/Mastercard tokens**). Only works when `source.id` is a token — not with `src_all` or `src_card`. Underlying scheme windows: Visa/Mastercard up to 30 days, mada and AMEX 14 days, others (e.g. PayPal) 7 days.

For 3D Secure, `redirect.url` is mandatory.

`authorize_debit: true` processes the authorize even where the network does not support it; mada only. Updating an authorize changes only `description` and `metadata`.

### Request example

```json
{
  "amount": 1,
  "currency": "KWD",
  "threeDSecure": true,
  "save_card": false,
  "description": "test description",
  "statement_descriptor": "sample",
  "metadata": { "udf1": "test" },
  "reference": { "transaction": "txn_0001", "order": "ord_0001" },
  "customer": {
    "first_name": "test",
    "last_name": "test",
    "email": "test@test.com",
    "phone": { "country_code": "965", "number": "50000000" }
  },
  "source": { "id": "tok_34nmhg7nbvh45d7g" },
  "auto": { "type": "VOID", "time": 100 },
  "post": { "url": "https://your_website.com/posturl" },
  "redirect": { "url": "https://your_website.com/returnurl" }
}
```

### Statuses

`INITIATED`, `ABANDONED`, `CANCELLED`, `FAILED`, `DECLINED`, `RESTRICTED`, `AUTHORIZED`, `CAPTURED`, `VOID`, `TIMEDOUT`, `UNKNOWN`.

- `INITIATED` — redirect the payer to `transaction.url`.
- `AUTHORIZED` — funds held.
- `CAPTURED` / `VOID` — settled or released.

### Capturing

There is no capture endpoint on `/v2/authorize`. Capture through the **Charges** API: `source: { "id": "auth_..." }` plus `customer: { "id": "cus_..." }`. Use the same currency and an amount up to the authorized one; capturing more than the outstanding authorized amount returns error `1150`. No payment agreement id is needed.

When capturing, **neither `customer_initiated` nor `threeDSecure` may be `false`**. Omit both or send `true`.

`asciisd/tap-php` also exposes `capture()` and `void()`, but both are **instance** methods — retrieve the object first. Calling them statically is a fatal error:

```php
// Release the hold
$authorize = \Tap\Authorize::retrieve($authorizeId, $user->tapOptions());
$authorize->void();

// Capture a charge object that supports it
$charge = \Tap\Charge::retrieve($chargeId, $user->tapOptions());
$charge->capture();
```

As with charges, an unpassed customer gets created (`customer.id` in the response) and `save_card: true` yields a `card.id` that must be tokenized before reuse.

## Refunds — `https://api.tap.company/v2/refunds`

| Operation | Method / path |
| --- | --- |
| Create a refund | `POST /v2/refunds` |
| Retrieve a refund | `GET /v2/refunds/{refund_id}` |
| List refunds | `POST /v2/refunds/list` |
| Download refunds (CSV) | `POST /v2/refunds/download` |

Refunds go back to the original card. Only successfully captured, not-yet-fully-refunded charges are eligible.

- **Full refund** — the whole amount, once per transaction.
- **Partial refund** — repeatable, but the total may not exceed the original amount (error `1161`).

### Request

Required: `charge_id`, `amount`, `currency`, `reason`.

| Field | Notes |
| --- | --- |
| `charge_id` | `chg_...` from the original charge. |
| `amount` | ISO decimals: 3 for BHD/KWD/OMR/JOD, 2 otherwise. |
| `currency` | Must match the original charge (error `1149`). |
| `reason` | `duplicate`, `fraudulent`, `requested_by_customer`, or free text. Max 250 chars. |
| `reference.merchant` | Your reference. |
| `reference.idempotent` | Prevents duplicate refunds on retry, for 24 hours. |
| `post.url` | Webhook for the refund result. |
| `metadata` | Free-form key/value pairs. |
| `destinations.destination[]` | Marketplace refund split. |

```json
{
  "charge_id": "chg_TS07A2120231341g9R42703981",
  "amount": 1,
  "currency": "KWD",
  "description": "Test Description",
  "reason": "requested_by_customer",
  "reference": { "merchant": "txn_0001" },
  "post": { "url": "https://your_url.com/post" }
}
```

### Statuses

Default logic: `PENDING` (balance checks, then forwarded to the bank) → `REFUNDED`. Failure states are `DECLINED`, `FAILED`, `RESTRICTED`, `TIMED_OUT`, `UNKNOWN`.

Refund logic v2 (opt-in via Tap support, beta): `ACCEPTED` (queued and handled manually by Tap — may stay here for a while), `REFUNDED`, `REJECTED`. `ACCEPTED` carries `response.code` `101`. Completion triggers a webhook to `post.url`.

Response fields: `id` (`re_...`), `object: "refund"`, `charge_id`, `amount`, `currency`, `status`, `created`, `date`, `reference.{id,gateway,payment,acquirer}`, `response.{code,message}`, `post.status`, `transaction.date.{created,completed}`, `wallet.debit`, `reverse_destination`, `reason`.

## Package mapping

`$user->refund($chargeId, $options)` calls `Tap\Refund::create(['charge_id' => $charge] + $options, $this->tapOptions())`. It does **not** default `amount`, `currency`, or `reason`, so pass all three explicitly; Tap requires them. Authorize is not wrapped — use `Tap\Authorize` with `$user->tapOptions()`.
