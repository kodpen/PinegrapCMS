---
name: erp-document-start-currency
description: Which currency a new ERP invoice, quote, purchase order, receipt or payment starts in (its account's), and what a picked price does when the currency changes
---

## Which currency does a new document start in?
- The one the account is kept in, while the ERP offers it (`erp_fx_account_currency()`, pure `erp_fx_start_currency()`, `includes/erp/fx.php`); the home currency otherwise, and always with foreign currencies off.
- New Invoice, New quote, New purchase order (also from Stock Planning) and Record a Receipt / Payment, opened from an account or with the account picked on the form. Before PR #20438 all of them started in the home currency: 12.35 typed for a maker kept in dollars was an order of 12.35 liras.

## When does it follow the account picked?
- Until a currency is picked by hand or a price or amount is typed: a typed figure is in the currency shown, so it is never put under another one.
- Editor: `followAccountCurrency()` in `erp_invoice_editor.js`, on new documents alone (`data-currency-follows`), asks `get_erp_products.php?zone_rate=1` (`currency`). Receipt form: the accounts' currencies are in the page.
- An address that brings an amount (a refund) keeps its own currency.
- The API is unchanged: a document sent without a currency is in the home one.

## What happens to a picked price when the currency changes?
- List prices and last costs are home currency figures. A price a pick wrote and nobody edited is emptied when the document goes to another currency, with the figure in the hint, and comes back with the home currency (`repriceForCurrency()`). A typed price, the discount and the campaign stay.
- Before, the box kept its number: a last cost of 599.58 TRY became 599.58 USD.
- Lines the server fills (Minimum stock, Stock Planning) carry their product (`data-erp-picked`), so they behave as picked ones, hint and tax zone rate included.
- A stored draft's prices are the document's own and are never emptied.
- A box left empty is stored as 0 and asked about when the invoice is issued: `erp-zero-price-asked.md`.

Tests: `tests/erp_importer_quarter_test.php`, `tests/erp_account_reprice_test.php`.

Related: docs/memory/erp/erp-fx-rate-on-a-document.md, docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/erp/erp-invoice-editor-catalog-offers.md
