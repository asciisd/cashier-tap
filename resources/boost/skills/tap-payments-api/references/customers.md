# Customers

`https://api.tap.company/v2/customers`

| Operation | Method / path |
| --- | --- |
| Create a customer | `POST /v2/customers` |
| Retrieve a customer | `GET /v2/customers/{customer_id}` |
| Update a customer | `PUT /v2/customers/{customer_id}` |
| List all customers | `POST /v2/customers/list` |

Customer ids look like `cus_TS06A5220231551Rl7y1408020`.

## Request fields

| Field | Type | Required | Notes |
| --- | --- | --- | --- |
| `first_name` | string | yes | Max 150 chars. |
| `middle_name` | string | no | Max 150 chars. |
| `last_name` | string | no | Max 150 chars. |
| `email` | string | conditional | Required if `phone` is not provided. |
| `phone` | object | conditional | Required if `email` is not provided. |
| `phone.country_code` | string | with `phone` | Digits only, no `+` (e.g. `965`). |
| `phone.number` | string | with `phone` | Without the country code. |
| `currency` | string | no | Preferred currency. |
| `metadata` | object | no | Free-form key/value pairs. |

```json
{
  "first_name": "Ahmed",
  "middle_name": "K",
  "last_name": "Customer",
  "email": "customer@test.com",
  "phone": { "country_code": "965", "number": "512345678" }
}
```

Update uses the same body against `PUT /v2/customers/{customer_id}` and still requires `first_name`.

## Behaviour worth knowing

- You do not have to pre-create customers. If a charge or authorize request carries inline customer details, Tap creates the customer and returns `customer.id` in the response — persist it.
- Once you have a `customer.id`, send `customer: { "id": "cus_..." }` alone; the other fields are ignored.
- List takes `limit`, `page` and `starting_after` (a customer id) in the body.
- A `customer.id` is required whenever you charge with a token created from a saved card, and whenever you save a card.
- Errors: `1104` customer id missing, `1105` invalid, `1106` not found, `1107` not matching, `1129` customer id or information required, `1130`–`1139` name/phone/email validation.

## Package mapping

`Asciisd\Cashier\Concerns\ManagesCustomer` maps the model to this payload via `tapCustomerFields()`:

```php
[
    'first_name' => $this->tapFirstName(),
    'last_name'  => $this->tapLastName(),
    'email'      => $this->tapEmail(),
    'phone'      => ['country_code' => $this->phone_code, 'number' => $this->phone],
]
```

`createAsTapCustomer()` writes the returned id to the `tap_id` column; `Cashier::findBillable($tapId)` reverses that lookup.
