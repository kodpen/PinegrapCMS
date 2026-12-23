---
name: erp-typed-rate-stays
description: ERP document forms: an answer of the server never writes over what was typed while it was on its way (exchange rate, zone VAT rate, scanned product); a later request ends an earlier one
---

## What happens to a rate typed while the recorded one is being fetched?
- It stays (#19037). Typing in the Exchange Rate box ends the request that was on its way (`refreshRate()`, `rateRequest` in `assets/js/erp_invoice_editor.js`).

Related: docs/memory/erp/erp-fx-rate-on-a-document.md
