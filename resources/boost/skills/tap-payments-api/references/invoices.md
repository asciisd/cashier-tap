# Invoices

`https://api.tap.company/v2/invoices`

| Operation | Method / path |
| --- | --- |
| Create an invoice | `POST /v2/invoices` |
| Retrieve an invoice | `GET /v2/invoices/{invoice_id}` |
| Update an invoice | `PUT /v2/invoices/{invoice_id}` |
| List all invoices | `POST /v2/invoices/list` |

An invoice is a Tap-hosted payment page with a shareable `url`. Ids look like `inv_...`.

## Request

Required: `due`, `expiry`, `customer`, `order`.

| Field | Type | Notes |
| --- | --- | --- |
| `due` | number | Due date, **milliseconds** since the Unix epoch. |
| `expiry` | number | Expiry date, milliseconds since the Unix epoch. Tap's field descriptions say "seconds", but every example value and response is in milliseconds. |
| `draft` | bool | Save without issuing. Default `false`. |
| `description` | string | Shown on the invoice. |
| `note` | string | Added to the invoice footer. |
| `mode` | string | `INVOICE` (invoice page), `PAY` (payment page), `INVOICEPAY` (both). |
| `notifications.channels` | array | `SMS`, `EMAIL`. |
| `notifications.dispatch` | bool | Default `true` — Tap sends the invoice automatically. |
| `currencies` | array | Currencies offered to the payer. Empty/null shows all available. |
| `payment_methods` | array | e.g. `BENEFIT`, `VISA`, `MASTERCARD`, `APPLE_PAY`. Empty/null shows all. |
| `customer` | object | `id`, or `first_name` / `last_name` / `email` / `phone.{country_code,number}`. |
| `order.amount` | number | Invoice total. |
| `order.currency` | string | Becomes the invoice currency. |
| `order.items[]` | array | Each item requires `amount`, `currency`, `quantity`; optional `name`, `description`, `product_id`, `image`, `discount.{type,value}`. |
| `order.shipping` | object | `amount`, `currency`, `provider`, `service`, `description`. |
| `order.tax[]` | array | `name`, `description`, `rate.{type,value}` (`P` percent / `F` fixed). |
| `charge.receipt.{email,sms}` | bool | Receipt delivery for the resulting charge. |
| `charge.statement_descriptor` | string | Payer statement descriptor. |
| `reference.invoice` / `reference.order` | string | Your own references. |
| `post.url` | string | Invoice response is posted here once paid. |
| `redirect.url` | string | Payer lands here after paying. |
| `retry_for_captured` | bool | Default `true`. Set `false` to send the payer to `redirect.url` instead of back to the invoice page after a failed attempt. |
| `metadata` | object | `udf1`…`udf3` or custom keys. |
| `lang_code` | header | `EN` / `AR`. |

```json
{
  "draft": false,
  "due": 1691481560000,
  "expiry": 1691481560000,
  "description": "test invoice",
  "mode": "INVOICE",
  "notifications": { "channels": ["SMS", "EMAIL"], "dispatch": true },
  "currencies": ["KWD"],
  "customer": { "id": "cus_TS03A1820231035i5FK2407026" },
  "order": {
    "amount": 22.159,
    "currency": "KWD",
    "items": [
      { "name": "iPhone", "description": "test", "amount": 10.599, "currency": "KWD", "quantity": 1 }
    ]
  },
  "post": { "url": "https://your_website.com/tap/webhook" },
  "redirect": { "url": "https://your_website.com/tap/receipt" },
  "reference": { "invoice": "INV_00001", "order": "ORD_00001" }
}
```

## List

`POST /v2/invoices/list` body: `period.date.{from,to}` (ms epoch), `reference.invoice[]`, `reference.order[]`, `track[]`, `page` (from 0), `limit` (default 25, max 50), `order_by: "created"`, `order`.

`track` values: `VIEWED`, `DELIVERED`, `NOT_DELIVERED`, `REMINDED`, `CREATED`, `UPDATED`, `PAYMENT_ATTEMPT`, `PAYMENT_FAILED`, `PAID`, `EXPIRED`, `REFUNDED`, `CANCELLED`, `DRAFT`.

## Response

`id` (`inv_...`), `object: "invoice"`, `status` (`CREATED`, …), `amount`, `currency`, `created`, `updated`, `url` (the hosted invoice link), `invoice_number`, `draft`, `due`, `expiry`, `mode`, `frequency`, `lang_code`, `order` (expanded with `items`, `tax`, `shipping`), `customer`, `track.{status,activity[]}`, `payment_methods`, `currencies`, `savecard`, `note`, `merchant_id`.

Errors come back as `{"error": {"code": "2100", "description": "Invalid json request"}}` for this resource (singular `error`, unlike the `errors[]` array used elsewhere).

Webhook hashstring for invoices uses `updated` instead of the gateway/payment references — see [webhooks.md](webhooks.md).

## Package mapping

`Asciisd\Cashier\Concerns\ManagesInvoices`:

- `User::tapInvoices($limit = 25)` → `Tap\Invoice::all(['limit' => $limit], Cashier::tapOptions())`.
- `$user->createTapInvoice($amount, $tradingAccount, $currency = null, $options = [])` builds a single-item order, sets `due` to 5 minutes from now (Tap rejects a `due` that is not in the future with "Due date is invalid") and `expiry` to 10 days out via `getPreciseTimestamp(3)` (milliseconds), and defaults `redirect.url` to `Cashier::redirectUrl()`. The currency falls back to `preferredCurrency()`, and `post.url` is set from `Cashier::webhookUrl()` only when `TAP_WEBHOOK_SECRET` is configured. Override anything through `$options`, which is merged over the defaults.
