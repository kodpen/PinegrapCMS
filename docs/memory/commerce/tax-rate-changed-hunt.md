---
name: tax-rate-changed-hunt
description: Bug hunt of a shop whose tax rate goes from 18 to 20 mid-month (PR #18554, 2026-12-23): marketplaces told of the new tax, the counter sale asks before a moved total; what read clean, what was left
module: marketplace_pricing_settings, local_order
---

## What did the hunt fix?
- Trendyol and n11 kept the price and VAT rate of the old zone rate. The scheduled job (`marketplace_pricing_requeue` in `job.php`) compares the tax each account was last sent at (`mp_pricing_requeue_tax_check()`, `data/temp/mp_pricing_tax.json`: Tax switch and default rate) and queues the account's products when it moved. The first run only notes it.
- Products > bulk edit of the tax rate, and an import file with only `tax_rate` / `taxable` (`mp_pricing_tax_columns()`), queued nothing. Both now queue the products they change.
- A counter sale open while the rate changed completed at a total the screen never showed ($59.00 shown, $60.00 taken). `pg_local_order_check()` compares `shown_total`, refuses once with a warning and redraws the cart; the next press completes. The API sends no `shown_total` and is not asked.

## Which records keep the rate they were sold at?
- A placed order, its receipt and e-mail (stored figures), the ERP invoice made from it later (`order_items.tax_rate`), its return and its refund by lines, a sent quote made into an invoice, a draft invoice when issued.
- The VAT report and the order report show both rates of one month apart and add up.

## Which take the rate of now?
- The checkout pages at each load. A rate changed between the page and the submit: refused once with the new total.
- An order made again from an old one, a cart quote (it keeps no price), a counter line, a product picked in an ERP editor.
- A payment page open while the rate changes: Stripe, PayPal and iyzico compare what was started with the order's total on the return and give the payment back when it moved. Read in the code, no service at hand.

## What stays as it is, asked and open?
- A repeating ERP invoice writes the rate of its source for ever, and a subscription renewal splits its fixed charge at the first order's rate. Neither note settles whether they should follow the new rate; nothing was changed.
- A repeating expense copies the rate of its source; correcting the expense reaches the repeat (`erp/erp-expense-change-reaches-repeat.md`).

## What was found and left as an issue?
- #18556: the Cart widget trusts a stored line tax at the old rate until the checkout is opened. #18557: quick edit of Taxable in the product list does not queue the marketplaces.

Tests: `tests/marketplace_pricing_settings_test.php`, `tests/explorer_handle_products_bulk_test.php`, `tests/import_products_marketplace_test.php`, `tests/local_order_test.php`.

Related: docs/memory/commerce/product-tax-rate.md, docs/memory/commerce/marketplace-price.md, docs/memory/commerce/counter-sale-base-currency.md, docs/memory/commerce/cart-tax-estimate.md
