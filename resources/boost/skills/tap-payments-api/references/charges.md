# Charges

`https://api.tap.company/v2/charges`

| Operation | Method / path |
| --- | --- |
| Create a charge | `POST /v2/charges` |
| Retrieve a charge | `GET /v2/charges/{charge_id}` |
| Update a charge | `PUT /v2/charges/{charge_id}` |
| List all charges | `POST /v2/charges/list` |
| Download charges (CSV) | `POST /v2/charges/download` |

A charge is also how you **capture an authorization**: pass the `authorize_id` as `source.id` and the customer id in `customer.id`.

## Request

Required: `amount`, `currency`, `customer`, `source`, `redirect`.

| Field | Type | Notes |
| --- | --- | --- |
| `amount` | number | Major units, ISO decimals (`100.5` = 100.50). Minimum 0.100. |
| `currency` | string | Uppercase 3-letter ISO code. |
| `customer` | object | Either `customer.id` alone, or `first_name` (required) + `email`/`phone`. |
| `customer.phone` | object | `country_code` (no `+`) and `number`. |
| `source` | object | `source.id` selects the payment method — see the table below. |
| `redirect.url` | string | Where Tap sends the payer after payment. Mandatory for KNET, mada, Benefit and 3DS. |
| `post.url` | string | Webhook URL. Tap POSTs the raw payload here. |
| `threeDSecure` | bool | Default `true`. |
| `save_card` | bool | Requires the Save Card feature on the merchant account and a customer phone number. |
| `customer_initiated` | bool | Default `true`. |
| `description` | string | Max 1000 chars. |
| `statement_descriptor` | string | Max 60 chars. |
| `metadata` | object | `udf1`…`udfN` or custom keys. Key max 250 chars, value max 1000. |
| `reference.transaction` | string | Your transaction reference, max 100 chars. |
| `reference.order` | string | Your order reference, max 100 chars. |
| `reference.idempotent` | string | Repeat calls return the first charge instead of creating a new one. |
| `order.id` | string | Links the charge to an existing Tap order. |
| `merchant.id` | string | Merchant ID from the dashboard (goSell → API Credentials). |
| `payment_agreement` | object | `id`, or `contract.id` for recurring/unscheduled agreements. |
| `destinations.destination[]` | array | Marketplace split: `{id, amount, currency}` per sub-merchant. Remainder stays in the master wallet. |
| `transaction.expiry` | object | `{period, type:"MINUTE"}`. Default 30, min 5, max 60. |
| `platform.id` / `payment_provider.technology.id` | object | Platform / provider routing. |
| `receipt.email` / `receipt.sms` | bool | No longer supported. |

### `source.id` values

| Value | Behaviour |
| --- | --- |
| `src_kw.knet` | KNET (Kuwait). Always returns `transaction.url`; redirect required. |
| `src_sa.mada` | mada (KSA). Always returns `transaction.url`. |
| `src_bh.benefit` / `src_benefitpay` | Benefit (Bahrain). `src_benefitpay` adds QR / app options. |
| `src_qa.qpay` | NAPS/QPay (Qatar). Redirect required. |
| `src_omannet` | OmanNet. Redirect required. |
| `src_eg.fawry` | Fawry (Egypt). Status becomes `IN_PROGRESS`; payer completes at a Fawry store. |
| `src_sa.stcpay` | STC Pay (KSA), by registered phone number. |
| `src_tabby.installement` | Tabby BNPL. |
| `src_apple_pay`, `src_google_pay`, `src_samsung_pay` | Wallets. |
| `src_card` | Tap-hosted page showing card methods only. Returns `transaction.url`. |
| `src_all` | Tap-hosted page showing every enabled method. Returns `transaction.url`. |
| `tok_...` | A token from the Token API, Card SDK, or Checkout SDK. |
| `auth_...` | Capture a previously authorized transaction. |

For PCI flows only, `source.card` carries an encrypted card and `source.on_file` must be set.

### Sample request

```json
{
  "amount": 10,
  "currency": "AED",
  "threeDSecure": true,
  "save_card": false,
  "customer_initiated": true,
  "description": "Test Description",
  "statement_descriptor": "Sample",
  "metadata": { "udf1": "test 1" },
  "reference": { "transaction": "txn_0001", "order": "ord_0001" },
  "customer": {
    "first_name": "Waleed",
    "last_name": "Asghar",
    "email": "w.asghar@tap.company",
    "phone": { "country_code": "971", "number": "586275033" }
  },
  "source": { "id": "src_all" },
  "post": { "url": "https://your_website.com/tap/webhook" },
  "redirect": { "url": "https://your_website.com/tap/receipt" }
}
```

## Response

Key fields: `id` (`chg_...`), `object: "charge"`, `status`, `amount`, `currency`, `transaction.url`, `transaction.created` (ms epoch), `reference.gateway`, `reference.payment`, `response.code`, `response.message`, `card.{first_six,last_four,scheme,brand,id}`, `source.payment_method`, `receipt.id`, `customer.id`, `redirect.status`, `post.status`, `activities[]`, `auto_reversed`.

### Statuses

`INITIATED`, `IN_PROGRESS`, `ABANDONED`, `CANCELLED`, `FAILED`, `DECLINED`, `RESTRICTED`, `CAPTURED`, `NOT CAPTURED`, `VOID`, `TIMEDOUT`, `UNKNOWN`.

- `INITIATED` — redirect the payer to `transaction.url`.
- `IN_PROGRESS` — not terminal. The payer still has to complete out of band (Fawry reference, bank transfer); wait for the webhook. Neither a success nor a failure.
- `CAPTURED` — money taken. This is the only success state.
- `NOT CAPTURED` — authorized but never captured. Note the **space**, not an underscore.
- Everything else is a failure; read `response.code` / `response.message` for the reason.

### Ids returned for reuse

- `customer.id` — Tap creates one for every successful transaction if you did not pass one. Persist it (the package stores it in `tap_id`).
- `card.id` — returned when `save_card: true` succeeded. Cannot be used directly as a source; tokenize it first.

## Package mapping

`Asciisd\Cashier\Concerns\PerformsCharges::charge()` builds this payload and `Asciisd\Cashier\Payment` interprets the response:

- `Payment::SUCCESS_RESPONSE` = `['CAPTURED']`
- `Payment::NEED_MORE_ACTION` = `['INITIATED']` → throws `PaymentActionRequired`, `actionUrl()` returns `transaction.url`
- `Payment::FAILED_RESPONSE` = `['ABANDONED', 'CANCELLED', 'FAILED', 'DECLINED', 'RESTRICTED', 'VOID', 'TIMEDOUT', 'UNKNOWN', 'NOT CAPTURED']` → throws `PaymentFailure`

This is **not** simply "every status that is not `CAPTURED` or `INITIATED`". `IN_PROGRESS` appears in no list, so an `IN_PROGRESS` charge (Fawry and other deferred methods) passes `Payment::validate()` without throwing while `isSucceeded()` and `isFailure()` both return `false`. Treat that combination as pending and settle it from the webhook — do not read a silent `validate()` as payment success.
