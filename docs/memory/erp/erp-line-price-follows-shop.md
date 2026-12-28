---
name: erp-line-price-follows-shop
description: The price a new line of a Sales invoice or Quote starts with is the one the shop charges the account: the lowest of list price, agreed price and campaign (erp_storefront_price); #19505
---

## Which price does a picked product bring to an ERP sales line?
- The one the shop would charge the same account: `erp_storefront_price()` weighs the agreed terms (own price, product discount, discount on everything) against the list price and the product's campaign, and the lowest is written.
- Own price 90.00, list price 100.00: 90.00. The list price is later lowered to 80.00: 80.00, on the line and in the shop. Before, the line still took 90.00 and the customer had two prices.
- An own price finer than a hundredth is weighed exactly and written to its last decimal (`erp-fine-account-price.md`). An agreed price at or above the list price is as if there were none: the line takes the list price and the campaign, if one runs. A campaign that makes the product cheaper than the terms wins too; the two never stack.
- Architect (2026-12-23): a line's proposed price follows the shop's rule, as the counter sale does (`workflow/decisions-made-product-307.md`).

## What stays as it is?
- A price or discount typed on the line, and every line already stored on an invoice, a quote or an order.
- A purchase line: it starts at the last purchase cost.
- A document in another currency: the price box stays empty and the hint names the main-currency price. The weighing is done in the main currency, where all three figures are kept.

## Where is it applied?
- `erp_storefront_line_product()` (pure, `includes/erp/storefront.php`) takes the terms off the product the editor gets when they do not win, and the campaign when they do; `get_erp_products.php` passes every answer through it (search, barcode, the lines read again when the account changes).
- `erp_product_for_line()` itself gives the terms as agreed; a new reader that proposes a sales price passes its product through `erp_storefront_line_product()`.
- The draft invoice made from a delivery note (`erp_waybill_invoice_locked()`) has no editor: `erp_storefront_line_figures()` gives its lines the price, discount and campaign the editor would write. A delivery note line keeps no price, so none can be typed there. Before, the draft took the bare list price.

Test: `tests/erp_line_price_follows_shop_test.php`.

Related: docs/memory/erp/erp-account-prices.md, docs/memory/erp/erp-price-account-change.md, docs/memory/commerce/counter-sale-base-currency.md
