---
name: tap-payments-api
description: "Reference for the Tap Payments REST API (api.tap.company/v2) used by asciisd/cashier-tap: authentication, charges, authorize/capture/void, refunds, customers, saved cards, tokens, recurring and merchant-initiated payments, POS terminal intents, invoices, webhook hashstring verification, statuses, response codes, and sandbox test data. Use when implementing, extending, or debugging any Tap payment flow in this package."
---

# Tap Payments API

## When to use this skill

Use this skill when working on anything that talks to Tap: adding a new Tap resource to `asciisd/cashier-tap`, changing charge/refund/invoice payloads, mapping Tap statuses to package exceptions, debugging a failing transaction or webhook, or writing tests against the Tap sandbox.

Source of truth: <https://developers.tap.company/reference/api-endpoint>. The full documentation index is machine-readable at <https://developers.tap.company/llms.txt> — fetch it before exploring pages that this skill does not cover, and append `.md` to any docs URL to get plain markdown. Some live pages are missing from that index (for example `reference/void-an-authorize` and `docs/merchant-initiated-transaction`). Last checked against the docs: 2027-01-01.

## Fundamentals

- Base URL: `https://api.tap.company/v2/{resource}`. Everything is REST + JSON.
- Auth: `Authorization: Bearer sk_test_...` or `sk_live_...`. The format is strict — `BASIC`, `basic`, quoted, or `$`-prefixed values all fail. Test and live modes use different keys.
- Optional `lang_code: en|ar` header controls the language of Tap-hosted redirect pages.
- Amounts are **major units with ISO decimal places**, not minor units: `10.5` means 10.50. `BHD`, `KWD`, `OMR`, and `JOD` use 3 decimals; everything else uses 2. Minimum charge is 0.100.
- Never log or commit secret keys. Only the secret key may call these endpoints; a public key returns error `2106`.

In this package, `Tap\*` SDK classes wrap these endpoints and `Cashier::tapOptions()` supplies the API key. Prefer the `Billable` trait methods over raw SDK calls (see the `cashier-tap-development` skill).

## Resource map

| Tap resource | Endpoint | SDK class | Package entry point |
| --- | --- | --- | --- |
| Charges | `POST/GET/PUT /v2/charges` | `Tap\Charge` | `$user->charge()` |
| Authorize | `POST/GET/PUT /v2/authorize` | `Tap\Authorize` | not wrapped |
| Refunds | `POST/GET /v2/refunds` | `Tap\Refund` | `$user->refund()` |
| Customers | `POST/GET/PUT /v2/customers` | `Tap\Customer` | `$user->createOrGetTapCustomer()` |
| Tokens | `POST /v2/tokens` | `Tap\Token` | not wrapped |
| Cards | `/v2/card/{customer_id}` | `Tap\Card` | not wrapped |
| Invoices | `POST/GET/PUT /v2/invoices` | `Tap\Invoice` | `$user->createTapInvoice()` |
| Intents (POS terminals) | `POST/GET /v2/intent`, `PUT /v2/intent/{id}/cancel` | none | not wrapped |
| Webhooks | your `post.url` | none (do not use `Tap\WebhookSignature`) | `VerifyWebhookSignature` middleware |

## Non-negotiable rules

1. **Redirect flows are the normal path, not an error.** KNET, mada, Benefit, OmanNet, NAPS/QPay, and any 3D Secure card charge return `status: INITIATED` plus a `transaction.url` (Fawry returns the URL with `IN_PROGRESS`). You must redirect the customer there. `redirect.url` is required in the request for these methods.
2. **A saved `card.id` can never be used as `source.id`.** Create a single-use token from the saved card first (`POST /v2/tokens` with `saved_card.card_id` + `saved_card.customer_id`), then pass `token.id` as `source.id` together with `customer.id`.
3. **Tokens are single-use and expire after 5 minutes.** Never store or reuse them.
4. **Always send `post.url` when you care about the final state.** Browser redirects are unreliable; the webhook is the server-side notification. Retrieve the object to reconcile if one never arrives. An undeliverable post leaves `post.status: ERROR` on the object.
5. **Always verify the webhook `hashstring` header** before acting on a payload. See [references/webhooks.md](references/webhooks.md).
6. **Use `reference.idempotent`** on charges and refunds that can be retried, so a repeat call returns the original result instead of double-charging. The key is honoured for 24 hours only.
7. **Never branch on raw status strings scattered through the codebase.** Map them once (the package does this in `Payment`).

## Reference material

Load only the file you need.

| File | Covers |
| --- | --- |
| [references/charges.md](references/charges.md) | Create/update/list charges, every request field, `source.id` values per payment method, response object, statuses, splits, expiry |
| [references/customers.md](references/customers.md) | Create/retrieve/update/list customers, required fields, phone object |
| [references/cards-and-tokens.md](references/cards-and-tokens.md) | Card tokens, saved-card tokens, Apple/Samsung/network tokens, save-card flow, **recurring / merchant-initiated charges**, card verify/retrieve/delete |
| [references/authorize-and-refunds.md](references/authorize-and-refunds.md) | Authorize, capture, void, auto capture/void windows, refund types, refund statuses and v2 logic |
| [references/invoices.md](references/invoices.md) | Hosted invoices, order/items/tax/shipping, modes, notification channels, statuses |
| [references/intents.md](references/intents.md) | POS terminal payments: create, retrieve, list, cancel, statuses, webhook shape |
| [references/webhooks.md](references/webhooks.md) | Post URL behaviour, hashstring computation per object type, PHP verification, package middleware |
| [references/errors-and-testing.md](references/errors-and-testing.md) | Charge/authorize/refund response codes, bad-request error codes, HTTP codes, sandbox test cards and expiry/CVV triggers |
