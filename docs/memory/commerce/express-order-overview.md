---
name: express-order-overview
description: Start file of the express order (one-page order) widget memory: what each express-order-*.md file holds, the code files, the tests
module: widgets_express_order, widgets_cart
---

## What is the express order widget?
- The one-page order of a site: the cart lines, billing, recipients and their shipping, payment method, terms and "Complete Order" on one designer page. Rendered by `_render_system_widget_express_order()` (`includes/fn/widgets_cart.php`) with the helpers in `includes/fn/widgets_express_order.php`; posted to `express_order.php`, which hands the order to `submit_order.php`.
- The classic page `get_express_order.php` keeps its own code and is not changed for the widget (`workflow/decisions-made-product.md`).

## Which file holds what?
- Totals as `submit_order()` charges them: `express-order-widget-totals.md`; payment method total and quantities changed before submit: `express-order-method-and-quantities.md`.
- An offer or affiliate code typed and sent with "Complete Order": `express-order-code-with-purchase.md`.
- How each summary row follows the address, the shipping and the gift card on any design: `express-order-summary-rows.md`.
- Tax address and the live tax call: `express-order-tax-address.md`.
- Recipients: `express-order-recipient-loop-area.md` (the "Recipient list" block) and `express-order-recipient-tokens.md` (its tokens).
- Order note and address book: `express-order-notes-address-book.md`; billing tick boxes: `express-order-tick-boxes.md`.
- Labels and accessible names: `express-order-field-labels.md`; the script's api.php address and language: `express-order-script-language.md`.
- What the bug hunt fixed and read clean: `express-order-hunt.md`.

## Where are the tests?
- `tests/express_order_*_test.php`, one per topic above (totals, live tax, tax address, quantities, surcharge, prefill boxes, labels, language, recipient loop values).

Related: docs/memory/commerce/order-totals-overview.md
