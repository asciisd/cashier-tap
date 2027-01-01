# Cards and Tokens

## Tokens — `https://api.tap.company/v2/tokens`

Tokens are **single-use** and expire after **5 minutes**. They stand in for a payment source in the Charges, Authorize, and Card APIs.

| Variant | Endpoint | Notes |
| --- | --- | --- |
| Card | `POST /v2/tokens` | Raw PAN. **Requires PCI compliance.** Use the Card Web SDK instead if you are not PCI certified. |
| Encrypted card | `POST /v2/tokens` | PCI flow with an encrypted payload. |
| Saved card | `POST /v2/tokens` | Uses `saved_card.card_id` + `saved_card.customer_id`. |
| Apple Pay | `POST /v2/tokens` | `type: "applepay"`. `token_data` = `{data, header: {transactionId, publicKeyHash, ephemeralPublicKey}, signature, version}`. `merchant` required. |
| Google Pay | `POST /v2/tokens` | `type: "googlepay"`. `token_data` = the parsed Google Pay token. |
| Samsung Pay | `POST /v2/tokens` | `type: "samsungpay"`. `token_data` = `{data}`. |
| Network token | `POST /v2/tokens` | `type: "schemetoken"`. `token_data.scheme_token` = `{number, exp_month, exp_year, name, payment_data: {cryptogram, eci}}`. |

The encrypted-card variant sends `card.crypted_data`: the card JSON, RSA-encrypted (PKCS#1 v1.5) with the public key Tap issues, base64 encoded.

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

### Google Pay token request

In the Google Pay button config use `gateway: "tappayments"` and your Tap merchant id as `gatewayMerchantId`. Send the JSON from `paymentData.paymentMethodData.tokenizationData.token` as `token_data`:

```json
{
  "type": "googlepay",
  "token_data": {
    "signature": "...",
    "intermediateSigningKey": { "signedKey": "...", "signatures": ["..."] },
    "protocolVersion": "ECv2",
    "signedMessage": "..."
  },
  "client_ip": "192.168.1.20",
  "merchant": { "id": "12345678" }
}
```

Google Pay works in UAE, Oman, Kuwait, Qatar and Bahrain with AED, OMR, KWD, QAR, BHD, plus USD.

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
2. On success, store **three ids** against your user: `card.id`, `customer.id` and `payment_agreement.id`.
3. To charge later: `POST /v2/tokens` with `saved_card.card_id` + `saved_card.customer_id`.
4. Charge with `source: { "id": "<token id>" }` **and** `customer: { "id": "cus_..." }`.

A saved `card.id` passed directly as `source.id` is rejected. Omitting the customer id when charging a saved-card token is also rejected.

## Recurring and merchant-initiated charges

Tap does not schedule renewals. Your application triggers each one, with a fresh token every time. The first payment must be customer-initiated with 3DS and `save_card: true`.

| Scenario | `save_card` | `customer_initiated` | `threeDSecure` | `source.on_file` | `payment_agreement.id` | Result |
| --- | --- | --- | --- | --- | --- | --- |
| First payment, card not saved | false | true | true | false | no | `INITIATED`, redirect |
| First payment, save card | true | true | true | false | no | `INITIATED`, redirect |
| Saved card, customer present, skip 3DS | false | true | false | true | required | `CAPTURED` |
| Saved card, customer present, force 3DS | false | true | true | true | required | `INITIATED`, redirect |
| Renewal, customer absent | false | **false** | **false** | true | required | `CAPTURED` |

(`AUTHORIZED` instead of `CAPTURED` on the Authorize API.)

Renewal charge body:

```json
{
  "amount": 1,
  "currency": "KWD",
  "customer_initiated": false,
  "threeDSecure": false,
  "save_card": false,
  "payment_agreement": { "id": "payment_agreement_TS07A4620230032t4K21406294" },
  "customer": { "id": "cus_TS01A4620230032p4KP1406279" },
  "source": { "id": "tok_2uKe58232153ZmxV138r5c637", "on_file": true },
  "reference": { "transaction": "txn_01", "order": "ord_01", "idempotent": "sub_42_2027_01" },
  "post": { "url": "https://your_website.com/tap/webhook" },
  "redirect": { "url": "https://your_website.com/tap/receipt" }
}
```

- A missing agreement id returns error `1216` ("Agreement id is missing").
- Non-3DS charges must be enabled on the live account by your Tap account manager; otherwise error `1109`.
- Liability for merchant-initiated charges sits with the merchant.
- KNET and Benefit do not support recurring.
- Some Tap samples omit `threeDSecure` or show it as `true` on a renewal. The parameter tables say `false`; send `false`.

Saved cards held by another provider (Stripe included) can be migrated. It is a PCI provider-to-provider transfer that the merchant starts by contacting Tap and the old provider, not an API call.

## Package mapping

`asciisd/tap-php` exposes `Tap\Token` and `Tap\Card` (`Card::all()`, `Card::retrieve()`, `Card::delete()`, `Card::verify()`). `cashier-tap` only reads `card_brand` / `card_last_four` columns via `ManagesPaymentMethods`; the token and card lifecycle is not wrapped, so use the SDK classes with `$user->tapOptions()`.

A renewal through the package. `charge()` lets `$options` add any field except `amount`, `source` and `customer`, so it cannot send `source.on_file`. Tap's scenario table lists `on_file: true`, but its recurring and merchant-initiated request samples omit it and the field reference makes it mandatory only for PCI flows. Start with `charge()`; if Tap rejects the renewal, send the JSON body above through `Tap\Charge::create($payload, $user->tapOptions())`:

```php
$token = \Tap\Token::create([
    'saved_card' => ['card_id' => $cardId, 'customer_id' => $user->tapId()],
], $user->tapOptions());

$payment = $user->charge(10, $token->id, [
    'customer_initiated' => false,
    'threeDSecure' => false,
    'save_card' => false,
    'payment_agreement' => ['id' => $paymentAgreementId],
    'reference' => ['transaction' => $renewalId, 'idempotent' => $renewalId],
]);
```

> `Card::update()` exists but is **not implemented**. It delegates to `Customer::updateSource()`, whose body is `throw new NotExistedMethodException` with the real request commented out ([Customer.php:91](vendor/asciisd/tap-php/lib/Customer.php#L91)). To change a saved card, delete it and save a new one.
