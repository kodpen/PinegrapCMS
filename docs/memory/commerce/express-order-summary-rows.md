---
name: express-order-summary-rows
description: Express order summary: how the page script finds each figure on any design (_eo_mark_summary_figures), rows that come and go (_eo_keep_live_rows), gift cards, amount charged and instalments (#17767)
module: widgets_express_order, widgets_cart
---

## How does the page script find the figures? (#17767, PR #17799)
- By class: `pg-eo-<name>-formatted` for subtotal, discount, tax, shipping, gift-card, surcharge, total-base (`__cart_total`), total (`__cart_total_with_surcharge`), charged.
- `_eo_mark_summary_figures()` (widgets_express_order.php) puts the class on at render: it wraps each summary token of the drawn tree in a span before the tokens are filled, except in an attribute, a script or a form control, with a `%%format%%`, or where the element has the class. So the binding is enough: a saved design, a shipped template, a converted classic layout and a token typed into a sentence are all reached, and no design is rewritten.
- A new figure for the script needs its token in that map and a `drawFigure()` call, not a class in the starter trees. The designer's copy (`totRow()` in style_designer.src.js) gives a class to the totals only, and needs no more.
- Symptom: the designer's copy, which every template's checkout is built from, had no class on its Subtotal, VAT and Shipping rows. The VAT row kept its old figure while the total moved, and a picked shipping method moved neither its row nor the posted total, so "Complete Order" was refused once.

## Which rows come and go?
- `has_tax` and `has_shipping_cost` stand for "the site takes tax" and "something ships", so those rows are always there. The widget's own table (`_eo_render_order_totals()`) shows its tax row at 0 as well.
- `has_gift_card`, `has_surcharge` and a classic layout's `has_subtotal_line` depend on the total. `_eo_keep_live_rows()` runs before the visibility pass: a row that may come (a card is applied, the site takes a surcharge) stays in the page with `display:none !important` and a `pg-eo-…-row` class, and `showRow()` shows or hides it. `!important`, for a row with `d-flex`.

## How is the summary redrawn?
- `redrawShipping()` sums the picked methods and calls `recomputeSidebarTotal()`, after a pick, a tax answer, and an address no method serves (the shipping row then reads "—"; a picked method of cost 0 reads "Free").
- The gift cards pay what they hold of the new total, as `pg_gift_card_applied_discount()` works it out; the server gives the balances and the gift card lines' part (`pg_express_order_gift_card_room()`). A cart drawn at 0 takes the cost of a paid method too.
- "Amount charged" is written in the base currency with its code, with or without the surcharge as the payment method has it.
- The script then fires `pg-eo-total` on the form. The instalment scripts (`_eo_installment_sync_js()`) put the chosen plan back on the same total, or ask for the plans again for a new one: they were priced on the first total before.

## What about the cart page?
- Its summary has no live script: every change reloads the page, so its rows always come from one calculation. Nothing to mark there.

## Where are the tests?
- `tests/express_order_summary_rows_test.php` runs the real script in Node over a small page.

Related: docs/memory/commerce/express-order-widget-totals.md, docs/memory/commerce/express-order-tax-address.md
