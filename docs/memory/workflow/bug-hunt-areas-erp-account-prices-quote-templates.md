---
name: bug-hunt-areas-erp-account-prices-quote-templates
description: The bug hunt in an ERP account's own prices and the quote templates (2026-12-04): three faults fixed, one issue opened (#13176), what was read clean
---

## Which area was it?
- `erp_account_prices.php`, `includes/erp/price_lists.php`, `includes/erp/storefront.php` (the account price rule), `pg_erp_member_prices()`, the terms in `erp_invoice_editor.js`, `includes/erp/quote_templates.php`, `api_quote_templates.php`, the template part of `add_erp_quote.php`.

## What was fixed?
- Add on Account prices copied the list price into the row; a price wins over a discount on the same row, so a discount typed next never applied in the editor or the store, and the row hid the account-wide discount. Now added with no terms; an empty row sets nothing (`erp-account-prices.md`).
- A sale in another currency took the main-currency list price or account price as the document's own (1.250,00 TRY as 1,250.00 USD). The box is now left to be typed, as on a purchase; the hint names the price (`erp-account-prices.md`).
- "Fill the lines" kept the id of a product deleted since the template was kept (`erp-quote-template-fill.md`).
- The account card's Account prices badge counted rows of deleted products.

## What became an issue?
- #13176: a template's prices fill unchanged into a quote of another currency, and the account's own prices are not laid over filled lines; keeping a currency changes what a template keeps (decision #3672).

## What was read clean?
- Quick edit of a price or a discount: `pg_list_edit_parse()` refuses 'abc' and a minus before `erp_kurus()` / `erp_fx_rate_in()` read them; over 100 refused by the save.
- The account-wide discount (`erp_account_discount_rate_parse()`), the one-hop "Uses the prices of" pointer, the storefront rule (lower of account and campaign, no stacking, gift cards and donations left out, no ghost session), VAT basis (catalogue prices are net, as ERP lines), rounding through `erp_apply_rate()`.
- Templates: visibility, write refusals, name matching, the API line reader, translations of the box.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-account-prices.md, docs/memory/erp/erp-quote-template-fill.md
