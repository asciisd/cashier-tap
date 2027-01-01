# Errors, Response Codes, and Test Data

## HTTP status codes

| Code | Meaning |
| --- | --- |
| 200 | Everything worked as expected. |
| 400 | Unacceptable request, often a missing required parameter. |
| 401 | No valid API key provided. |
| 402 | Parameters were valid but the request failed. |
| 403 | Access denied. |
| 404 | Requested resource does not exist. |
| 409 | Conflicts with another request. |
| 429 | Rate limited — back off exponentially. |
| 500 / 502 / 503 / 504 | Tap-side failure. |

## Error envelope

```json
{ "errors": [ { "code": "1144", "description": "Charge not found" } ] }
```

Some responses add `"error": "REQUIRED_INPUTS_INVALID"` alongside `code` and `description`. The Invoices API uses a singular `error` object instead of the `errors` array.

## Charge response codes (`response.code`)

| Code | Message |
| --- | --- |
| 000 | Captured |
| 100 | Initiated |
| 301 | Abandoned |
| 302 | Canceled |
| 303 | Deferred |
| 304 | Expired |
| 401 | Failed |
| 402 | Failed, Invalid Parameter |
| 403 | Failed, Duplicate |
| 404 | Failed, Locked |
| 405 | Failed, Invalid Card No |
| 406 | Failed, Invalid Expiry |
| 407 | Failed, Expired Card |
| 408 | Failed, Unspecified Failure |
| 501 | Declined |
| 502 | Declined, Incorrect CSC/CVV |
| 503 | Declined, 3D Security - Incorrect |
| 504 | Declined, 3D Security - Card not Enrolled |
| 505 | Declined, Insufficient Funds |
| 506 | Declined, Transaction Type Not Supported |
| 507 | Declined, Card Issuer |
| 508 | Declined, Card Issuer - No Reply |
| 509 | Declined, Card Issuer - Do not Contact |
| 510 | Declined, Card Issuer - Referral Response |
| 511 | Declined, Card Issuer - Error |
| 512 | Declined, Not Authenticated |
| 513 | Declined, Card Acquirer - Error |
| 514 | Declined, Card Issuer - Risk Check |
| 515 | Declined, Tap |
| 516 | Declined, Authentication Failed |
| 701 | Restricted |
| 702 | Restricted, Retry Limit Exceeded |
| 703 | Restricted, Bank |
| 704 | Restricted, Tap |
| 801 | Timed Out |
| 901 | Unknown |

Authorize uses the same table plus `001 Authorized` and `601 Void`.

## Refund response codes

| Code | Message |
| --- | --- |
| 000 | Refunded |
| 100 | Pending |
| 101 | Accepted (refund logic v2) |
| 200 | In Progress |
| 301 | Canceled |
| 401 | Failed |
| 402 | Failed, Invalid Parameter |
| 403 | Failed, Duplicate |
| 501 | Declined |
| 502 | Declined, Insufficient Balance |
| 503 | Declined, Refund not Supported |
| 504 | Declined, Partial Refund not Supported |
| 601 | Restricted |
| 602 | Restricted, Bank |
| 701 | Timed Out |
| 801 | Unknown |

## Bad-request error codes

Auth and request envelope: `1100` header values missing, `1101` key/environment mismatch, `1102` request values empty, `1103` required inputs invalid, `2100` invalid JSON, `2101` server unavailable, `2102` request not found, `2103` application required, `2104` invalid API key, `2105` API credentials required, `2106` public key used instead of secret, `2107` authorization required, `2108` missing permission, `9998` invalid currency or amount, `9999` internal server error.

Customer: `1104` id missing, `1105` id invalid, `1106` not found, `1107` id not matching, `1129` id or information required, `1130`–`1134` name validation, `1135`–`1137` phone validation, `1138` invalid email, `1139` phone or email required.

Card and source: `1108` save card not enabled, `1116` save card unsupported for this transaction, `1124` source id missing, `1125` source id invalid, `1126` source already used, `1140` invalid card number, `1141` invalid card expiry, `1163` card not supported, `4100` card name may only contain 10 integer values, `4101` card expired, `4102` CVC too short/long.

Flow and amounts: `1109` non-3DS not allowed, `1110`/`1111` redirect URL missing/invalid, `1117` invalid amount, `1118`/`1119` currency invalid or unsupported, `1120` statement descriptor invalid or over 60 chars, `1121` description over 1000 chars, `1122`/`1123` order/transaction reference over 100 chars, `1127`/`1128` metadata key/value too long, `1149` currency mismatch, `1151` gateway timed out, `1162` row count must be ≤ 50.

Authorize: `1112` id missing, `1113` id invalid, `1114` check the authorize status, `1115` not found, `1150` capture exceeds outstanding authorized amount, `1152`/`1153` invalid auto schedule type/time.

Merchant-initiated: `1216` payment agreement id missing.

Intents: `7022` for every invalid-data case; read `description` for the cause.

Charge and refund: `1142`–`1144` charge id missing/invalid/not found, `1145`–`1148` authenticate type and confirmation code, `1156`/`1157` refund reason missing or too long, `1158`–`1160` refund id missing/invalid/not found, `1161` requested refund amount exceeds.

Marketplace: `1164` invalid merchant id, `1165`–`1168` transfer id and amount, `1169` destination and application cannot be combined, `1170` invalid transfer currency, `1171` duplicate destination id, `1172` invalid destination id.

BIN: `1154` BIN missing, `1155` BIN invalid.

## Sandbox test data

Test keys start with `sk_test_`. The package's `TestCase` refuses to boot with anything else.

### Local payment methods

| Method | Card number | Expiry | PIN | Result |
| --- | --- | --- | --- | --- |
| KNET | 8888880000000001 | 09/30 | 1234 | CAPTURED |
| KNET | 8888880000000002 | 09/30 | 1234 | CAPTURED |
| KNET | 8888880000000001 | 05/21 | 1234 | NOT CAPTURED |
| Benefit | 4600410123456789 | 12/27 | 1234 | CAPTURED |
| Benefit | 7777770123456789 | 12/27 | 1234 | NOT CAPTURED |
| Benefit | 1111110123456789 | 12/27 | 1234 | DECLINED |
| Naps/QPay | 4215375500883243 | 12/26 | 944 (OTP 1234) | CAPTURED |
| Naps/QPay | 4712580028965277 | 12/26 | 878 (OTP 1234) | CAPTURED |
| Naps/QPay | 5318012475972742 | 10/26 | 944 (OTP 1234) | CAPTURED |
| Jaywan | 6690109000011008 | 01/39 | 100 | CAPTURED (confirmed) |
| Jaywan | 6690109000011016 | 01/39 | 100 | CAPTURED |
| Jaywan | 6690109000011024 | 01/39 | 100 | DECLINED (516) |
| Jaywan | 6690109000011032 | 01/39 | 100 | DECLINED (516) |
| Jaywan | 6690109000011057 | 01/39 | 100 | DECLINED, not 3DS enrolled |
| Jaywan | 6690109000011065 | 01/39 | 100 | DECLINED, not 3DS enrolled |

Tap has confirmed only the first Jaywan card; it lists the other results as still being validated. Jaywan needs AED.

The Naps/QPay expiries above are what Tap still publishes, but they fell in 2026. If those cards fail, check <https://developers.tap.company/reference/testing-cards> for new dates before debugging your code.

On the KNET test page, choose **KNET Test Card [KNET1]** from the bank dropdown.

### Credit / debit cards

| Method | Card number | 3DS enrolled |
| --- | --- | --- |
| Mastercard | 5123450000000008 | Yes |
| Mastercard | 5111111111111118 | No |
| VISA | 4508750015741019 | Yes |
| VISA | 4012000033330026 | No |
| VISA | 4440000009900010 | Yes |
| VISA | 4440000042200014 | Yes |
| VISA | 4440000042200022 | Yes |
| AMEX | 345678901234564 | Yes |
| AMEX | 371449635398431 | No |
| mada | 4464040000000007 | Yes |
| mada | 5588480000000003 | No |
| OmanNet | 4837915060379278 | Yes |

### Expiry date drives the outcome

| Expiry | Response |
| --- | --- |
| 01/39 | APPROVED |
| 05/22 | DECLINED |
| 04/27 | EXPIRED_CARD |
| 08/28 | TIMED_OUT |
| 01/37 | ACQUIRER_SYSTEM_ERROR |
| 02/37 | UNSPECIFIED_FAILURE |
| 05/37 | UNKNOWN |
| 07/30 | APPROVED (OmanNet) |

### CSC / CVV

| Scheme | Value | Gateway result |
| --- | --- | --- |
| Mastercard & VISA | 100 / 101 / 102 | MATCH / NOT_PROCESSED / NO_MATCH |
| AMEX | 1000 / 1010 / 1020 | MATCH / NOT_PROCESSED / NO_MATCH |
| OmanNet | 844 (OTP 9999) | MATCH |

### STC Pay test numbers

Country code 966, numbers `548220713`, `550955806`, `554748162`, `554774102`.
