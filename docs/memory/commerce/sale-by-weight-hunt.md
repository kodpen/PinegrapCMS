---
name: sale-by-weight-hunt
description: Bug hunt of a farm shop selling by weight (2026-12-24): ERP documents take a fraction of a unit, the cart, till, orders and stock only whole units; what was fixed and left
module: ecommerce
---

## Can a product be sold by the kilo with a fraction?
- Not in the store: `order_items.quantity` and `products.inventory_quantity` are whole numbers. The cart, the till, an order and the stock take whole units, so a shop sells a pack of a set weight (250 g, 500 g) as the unit. The site shows the price per kilo beside the pack's price once the product has a content (`unit-price-shop-window.md`, `unit-price-cart-line.md`).
- In the ERP yes: a document's line keeps four decimal places (`erp/erp-line-quantity-places.md`) and a unit such as KGM. A walk-in's 0.385 kg is a typed sales invoice, not a till sale.
- A placed order's lines are not changed by staff (`order-changed-by-shop-hunt.md`): they refund a line or an amount, or cancel. Whether more is wanted is #19491.

## What did the hunt fix?
- A typed `0,385` was 385 on a store whose country writes a decimal point (three digits behind one comma were always a group): 0.385 kg was invoiced as 385 kg. The comma groups only behind one to three digits that do not start with a zero, in `erp_quantity_in()`, `parseQuantity()` (`erp_invoice_editor.js`) and `rate()` (`add_erp_expense.php`), which stay alike.
- A document with a part of a unit left the stock as it was and nobody was told why. The Stock card now gives the reason, and issuing an invoice or a return warns by product with the way to a stock count (`erp_stock_fraction_warnings()`). Not said for an order's documents (the order moved the stock) or a product without stock tracking. A whole figure (240 m²) does move it, and is named too (`erp/erp-stock-measure-notice.md`).
- The card refund by lines cut what was left on a line to whole pieces: after a return of 0.38 of 2, 1.62 could be refunded as 1 only, 0.62 not at all. Such a line gets a text box, its rest as the maximum and a price for it (`erp_order_refund_fraction()`); a line of whole pieces is as before.
- The panel's quote, the invoice drawer and the return screen print the unit beside the quantity (`erp_quantity_unit_html()`); the invoice screen, the papers and the customer's quote page followed (#19488, `erp/erp-line-unit-shown.md`).
- A purchase of 24.35 kg taken back left a wrong average cost (#19490): `erp/erp-stock-part-taken-back-cost.md`.

## What was read clean?
- On a sandbox, Turkish and English: 24.35 kg bought, 1.62 kg and 0.385 kg sold with their line totals and VAT; a return of 0.38; Profit and loss by product adds the kilos up (3.24) with their net sales and cost.
- In the code: the stock count's boxes refuse a fraction in words; the classic cart and the order form refuse `1,5` (`cart-posted-quantity.md`).

## What was left, and what became of it?
- Done since: the till's quantity box and `0,385` (#19486, `ui/decimal-boxes-are-text.md`), a designed cart that dropped 1.5 without a word (#19487, `cart-refused-quantity-designed.md`), Stock Planning's rounding of 0.385 kg to nothing (#19489, `erp/erp-stock-days.md`), the e-mail after a refund of a part (#19492, `order-part-refund-mail.md`).
- Open: a fraction in the store and a placed order's lines changed by staff (#19491).

Tests: `tests/erp_editor_quantity_test.php`, `tests/erp_stock_fraction_test.php`, `tests/erp_line_unit_shown_test.php`, `tests/erp_order_refund_test.php`, `tests/erp_money_test.php`.

Related: docs/memory/commerce/cart-posted-quantity.md, docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/erp/erp-number-input-and-display.md, docs/memory/erp/erp-order-refund-lines-noted.md
