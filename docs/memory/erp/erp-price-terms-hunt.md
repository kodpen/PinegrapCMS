---
name: erp-price-terms-hunt
description: Bug hunt of ERP account prices (erp_account_prices.php and the line editor's use of them, 2026-12-18): what was fixed, what read clean, what was left
---

## What was fixed?
- Line editor (`assets/js/erp_invoice_editor.js`, `fillFromProduct()`): a discount an account's terms put in a line's discount box stayed there when another product was picked on the same line. Picking eBook (account discount 12.5) and then Software (account's own price 450.00) gave 450.00 less 12.5%. Now the line remembers the discount the terms wrote (`data-erp-terms-discount`) and clears it on the next pick while the box still holds it; a discount typed by hand stays.
- The same on a reopened draft invoice or a saved quote (#16544, PR #16551): only a pick set the mark, so a saved line's terms discount was kept as typed by hand (450.00 and 12.5 % off). `erp_invoice_form_cards()` now marks a drawn sale line (`data-erp-terms-discount` on its row) when `erp_invoice_form_terms_discount()` finds its discount equal to the account terms' discount for its product (no own price).
- Why the drawing marks it, not a flag stored on the line: no schema change, and old drafts and quotes are covered. A hand-typed discount that happens to equal the terms is treated as the terms'.
- The line hint "The account's own price (list price …)" gave the list price in the input box format (599.00) in a Turkish panel (#16545); it now uses `formatMoney()` like the rest of the hint ("599,00 USD").
- Account prices list: the Discount % column showed `12.5` next to `$14,95` in Turkish. The cell now uses the panel language's decimal mark (`erp_account_rate_shown()`); the input boxes keep `erp_account_rate_input()`, which the readers take back.
- The screen's Add, Search and Discount card Save buttons were old `btn` parts; they are now `pg-button` / `pg-icon-button`, like the Shared prices card's Save.

## What read clean?
- Discount over 100 or negative: the quick edit refuses a minus (`pg_list_edit_parse()` type `decimal`), `erp_account_prices_save()` refuses over 100; the account-wide box uses `erp_account_discount_rate_parse()`.
- Price in minor units: `erp_kurus()` builds whole kurus from digits; the store's `erp_storefront_account_price()` rounds with `round()` and `erp_apply_rate()`.
- The same product twice: the table's key is (account_id, product_id); Add is `INSERT IGNORE`.
- Deleted product: the list and the badge count use an INNER JOIN; a quick edit of one answers "Product not found."
- Own price and discount on one row: the price wins, in the editor and the store, as the screen's help says.
- Another currency: the editor leaves the unit price empty and the hint names the main-currency price.
- Read-only accountant: `validate_erp_access()` refuses every POST; the quick edit has its own check.
- Escaping: product names, SKUs, account titles in the heading, breadcrumb and pointer warning are escaped (checked with `<b>` in a title).
- Phone (390 px) and 1,440 px, light and dark: no horizontal scroll, no PHP notice, no console error.

## What was left?
- Changing the account on an invoice or quote after lines were filled keeps the old account's terms on those lines (only the zone tax rate follows the account). Owner (2026-12-19, `workflow/decisions-made-product-255.md`): a price the system wrote follows the new account. Given out as one job, not in the code on 2026-12-19; its PR removes this line.
- A discount typed below 0.0005 is stored as 0.000 and the row stays on the list with no term; not an ordinary step.
