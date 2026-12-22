---
name: api-returns-carrier-refusals
description: POST /returns/{id}: a carrier sent by its name is kept as the site's key and finds its return code; a driver refund above the payment money names the most the service can give back
module: returns
---

## May a carrier be sent by its name?
- Yes, with approve and ship. `api_return_carrier()` (`includes/api/resources/returns.php`) keeps the site's key for a carrier's key, whole name or alias, in any letter case. Words inside a longer text are not read: "Aras Ekspres" stays as typed.
- `api_return_carrier_code()` finds a typed carrier's latest code in any letter case, as `pg_return_approval_defaults()` does.
- Symptom fixed: "Yurtiçi Kargo" was kept as text, so the customer's approval mail had no return code and Create Return Label found no service for the return.
- The Workspace's change card reads the key only (`ws_ai_store_return_options()`): issue #17760.

## What does a driver refund above the payment money answer?
- An order partly paid with a gift card or store credit: the service gives back the payment money alone. An amount within the two together is refused (422, `amount`) with the screen's sentence, which names the most the service can give back; `manual` takes it.
- Above both, the plain "exceeds the remaining refundable amount".

## Tested?
- `tests/api_returns_test.php`. Not run against a database.

Related: docs/memory/api/api-returns.md, docs/memory/commerce/order-returns.md
