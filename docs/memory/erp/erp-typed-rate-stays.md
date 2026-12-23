---
name: erp-typed-rate-stays
description: ERP document forms: a late answer of the server never writes over what was typed meanwhile (exchange rate, zone VAT rate, scanned product); a later request ends an earlier one
---

Script: `assets/js/erp_invoice_editor.js`, loaded by New Invoice, Draft Invoice, and the add and edit screens of quotes, purchase orders and delivery notes (the last has no rate and no VAT box).

## What happens to an exchange rate typed while the recorded one is being fetched?
- It stays (#19037). Typing in the box ends the request on its way (`rateRequest++`), and every call of `refreshRate()` does too, also one that asks nothing: back on the home currency, the late answer had filled the box with the other currency's rate.
- Symptom: 1.3 typed right after the date was changed turned into the recorded 1.12 and was saved so.

## Why is the box empty while the rate of a new date is awaited?
- The recorded rate of the date before is taken out when the request starts. A form saved in that moment sent it with the new date, and the document stored it as "Entered by hand". Sent empty, the server picks the recorded rate of the date itself (`erp_fx_rate_pick()`, `erp-fx-rate-on-a-document.md`). A request that fails leaves the box empty for the same reason.

## What else does the script fill from an answer?
- A zone's VAT rate after a change of account (`refreshZoneRates()`): the lines are looked at again when the answer comes, so a rate typed meanwhile stays, and only the answer for the account chosen last is used (`zoneRequest`).
- A scanned product: when the account changed while it was being read, it is read again, or the line kept the old account's price and VAT rate.
- The account's prices and discounts (`repriceForAccount()`) had both checks already (`erp-price-account-change.md`). The product search answers only the text typed last.

## How is it tested?
- `tests/erp_typed_rate_test.php` runs the functions under Node and lets the answers go in the order it wants.

Related: docs/memory/erp/erp-fx-rate-on-a-document.md, docs/memory/erp/erp-invoice-editor-catalog-offers.md
