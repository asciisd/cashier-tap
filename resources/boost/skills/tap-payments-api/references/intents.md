# Intents (POS terminals)

`https://api.tap.company/v2/intent` (singular)

An intent pushes a payment to a physical SmartPOS terminal. Use it only for in-person payments; online payments use [charges.md](charges.md).

| Operation | Method / path |
| --- | --- |
| Create an intent | `POST /v2/intent` |
| Retrieve an intent | `GET /v2/intent/{intent_id}` |
| List intents | `POST /v2/intent/list` |
| Cancel an intent | `PUT /v2/intent/{intent_id}/cancel` |

## Request

Required: `scope`, `idempotent`, `merchant`, `order`, `customer`, `post`.

| Field | Notes |
| --- | --- |
| `scope` | `CHARGE`. |
| `present_payments` | Always `true` for terminals. Amount limit 1,000,000. |
| `idempotent` | Top level here, **not** under `reference`. |
| `merchant.id` | `merchant_...`. |
| `merchant.terminal.id` | `terminal_...`. |
| `merchant.terminal.terminal_device` | `{id, serial_number}`, both required. |
| `order` | `amount`, `currency`, `items.list[]` required. Optional `reference`, `description[]`, `tax[]`, `discount`, `shipping`, `metadata`. |
| `customer.name[]` | Array of `{first, last, middle, title}`; `first` and `last` required, minimum 3 characters. |
| `customer.contact` | `email` and `phone.{country_code,number}`. |
| `post.url` | Receives the final result. |

```json
{
  "scope": "CHARGE",
  "present_payments": true,
  "idempotent": "pos_order_40",
  "merchant": {
    "id": "merchant_xxx",
    "terminal": {
      "id": "terminal_xxx",
      "terminal_device": { "id": "terminal_device_xxx", "serial_number": "564xxx888" }
    }
  },
  "order": {
    "amount": 1,
    "currency": "KWD",
    "reference": "40",
    "items": {
      "count": 1,
      "list": [
        { "quantity": 1, "product": { "amount": 1, "category": "PHYSICAL_GOODS", "name": [{ "text": "Coffee", "lang": "en" }] } }
      ]
    }
  },
  "customer": {
    "name": [{ "first": "Test", "last": "Customer" }],
    "contact": { "email": "test@test.com", "phone": { "country_code": "965", "number": "50000000" } }
  },
  "post": { "url": "https://your_website.com/tap/intent-webhook" }
}
```

A terminal that is already handling a transaction returns `400`.

## Statuses

| `response.code` | Meaning |
| --- | --- |
| 100 | Initiated |
| 101 | Processing |
| 000 | Processed |
| 302 | Cancelled |

`PROCESSED` means the intent finished, **not** that money was taken. Check `charge.charges[].status` for `CAPTURED`.

## Cancel

Works only while the status is `INITIATED` and a terminal transaction is linked. Otherwise it returns error `7022`, including when a charge was already captured.

## List

Body: `page`, `limit`, `period.date.{from,to}` (ms epoch). The response has `count`, `total_count` and `has_more`.

## Webhook

`object: "intent"`, final `status: "PROCESSED"`, with the resulting charges in `charge.charges[]` (`chg_...` ids, for example `source.id: "src_knet_terminal"`). Amount and currency are under `order`, not at the top level.

## Package mapping

Not wrapped, and `asciisd/tap-php` has no `Intent` class. Use Laravel's HTTP client with the secret key. Point `post.url` at your own route: `POST {cashier.path}/webhook` validates top-level `amount`, `currency` and `transaction.created`, which intents lack.
