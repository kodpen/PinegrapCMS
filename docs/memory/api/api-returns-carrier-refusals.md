---
name: api-returns-carrier-refusals
description: POST /returns/{id}: a carrier sent by its name is kept as the site's key and finds its return code; a driver refund above the payment money names the most the service can give back
module: returns
---

## May a carrier be sent by its name?
- Yes, with approve and ship. The route reads it with the shared `pg_return_carrier()` (`includes/fn/returns.php`), which keeps the site's key for a carrier's key, whole name or alias, in any letter case. Words inside a longer text are not read: "Aras Ekspres" stays as typed.
- `pg_return_carrier_with_code()` finds a typed carrier's latest code in any letter case, Turkish capitals too. A code kept for the very spelling comes first, then one whose name reads the same ("Öz Kargo", "Oz Kargo").
- Symptom fixed: "Yurtiçi Kargo" was kept as text, so the customer's approval mail had no return code and Create Return Label found no service for the return.
- The Workspace's change card (`ws_ai_store_return_options()`) reads through the same functions: key, name or alias.

## What does a driver refund above the payment money answer?
- An order partly paid with a gift card or store credit: the service gives back the payment money alone. An amount within the two together is refused (422, `amount`) with the screen's sentence, which names the most the service can give back; `manual` takes it.
- Above both, the plain "exceeds the remaining refundable amount".

## Tested?
- `tests/api_returns_test.php`. Approve and ship were called on a sandbox with a key, names, aliases and unknown carriers; the driver refund was not.

Related: docs/memory/api/api-returns.md, docs/memory/commerce/order-returns.md
