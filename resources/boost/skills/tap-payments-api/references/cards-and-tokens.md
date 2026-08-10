# Cards and Tokens

## Tokens — `https://api.tap.company/v2/tokens`

Tokens are **single-use** and valid for only a few minutes. They stand in for a payment source in the Charges, Authorize, and Card APIs.

| Variant | Endpoint | Notes |
| --- | --- | --- |
| Card | `POST /v2/tokens` | Raw PAN. **Requires PCI compliance.** Use the Card Web SDK instead if you are not PCI certified. |
| Encrypted card | `POST /v2/tokens` | PCI flow with an encrypted payload. |
| Saved card | `POST /v2/tokens` | Uses `saved_card.card_id` + `saved_card.customer_id`. |
| Apple Pay | `POST /v2/tokens` | Wraps the encrypted Apple Pay payment token. |
| Samsung Pay | `POST /v2/tokens` | Wraps the encrypted Samsung Pay token. |
| Network token | `POST /v2/tokens` | Single-use network token. |

### Card token request

```json
{
  "card": {
    "number": 4508750015741019,
    "exp_month": 1,
    "exp_year": 2039,
    "cvc": 100,
    "name": "test user",
    "address": {
      "country": "Kuwait",
      "line1": "Salmiya, 21",
      "city": "Kuwait city",
      "street": "Salim",
      "avenue": "Gulf"
    }
  },
  "client_ip": "192.168.1.20"
}
```

### Saved-card token request

```json
{
  "saved_card": {
    "card_id": "card_RtPG1623834SD1e278H2q99",
    "customer_id": "cus_TS01A3020231134Ks4x2703949"
  },
  "client_ip": "127.0.0.1"
}
```

### Token response

`id` (`tok_...`), `status` (`ACTIVE`), `object: "token"`, `type: "CARD"`, `purpose: "CHARGE"`, `used`, `live_mode`, `created`, plus a `card` object with `id`, `on_file`, `customer`, `funding`, `fingerprint`, `brand`, `scheme`, `exp_month`, `exp_year`, `first_six`, `first_eight`, `last_four`, `name`, and `issuer.{bank,country,id}`.

Token errors: `1140` invalid card number, `1141` invalid expiry, `4101` expired card, `4102` bad CVC, `1126` source already used.

## Cards — `https://api.tap.company/v2/card/{customer_id}`

Saved cards let customers check out without re-entering details. The Save Card feature must be enabled on the merchant account by your Tap account manager.

| Operation | Method / path |
| --- | --- |
| Retrieve a card | `GET /v2/card/{customer_id}/{card_id}` |
| List all cards | `GET /v2/card/{customer_id}` |
| Verify a card | `POST /v2/card/verify` |
| Delete a card | `DELETE /v2/card/{customer_id}/{card_id}` |

- The list endpoint returns the 10 most recent cards; page further with `limit` and `starting_after`.
- Verify returns `INITIATED` (redirect the payer to `transaction.url` to finish verification), `VALID`, or `INVALID`. Pass `save_card: true` to verify and save in one step.

Card object fields: `id` (`card_...`), `object`, `customer`, `funding`, `fingerprint`, `brand`, `scheme`, `exp_month`, `exp_year`, `first_six`, `last_four`, `name`, `address`, `issuer.{bank,country,id}`.

## The save-and-reuse flow

1. Charge or authorize with `save_card: true` and a real customer (phone number required).
2. On success, read `card.id` from the response and store it against your user together with `customer.id`.
3. To charge later: `POST /v2/tokens` with `saved_card.card_id` + `saved_card.customer_id`.
4. Charge with `source: { "id": "<token id>" }` **and** `customer: { "id": "cus_..." }`.

A saved `card.id` passed directly as `source.id` is rejected. Omitting the customer id when charging a saved-card token is also rejected.

## Package mapping

`asciisd/tap-php` exposes `Tap\Token` and `Tap\Card` (`Card::all()`, `Card::retrieve()`, `Card::delete()`, `Card::verify()`). `cashier-tap` only reads `card_brand` / `card_last_four` columns via `ManagesPaymentMethods`; the token and card lifecycle is not wrapped, so use the SDK classes with `$user->tapOptions()`.

> `Card::update()` exists but is **not implemented**. It delegates to `Customer::updateSource()`, whose body is `throw new NotExistedMethodException` with the real request commented out ([Customer.php:91](vendor/asciisd/tap-php/lib/Customer.php#L91)). To change a saved card, delete it and save a new one.
