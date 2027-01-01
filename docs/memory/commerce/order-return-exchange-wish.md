---
name: order-return-exchange-wish
description: The buyer's wish on a return line, "Money back" or "Another size or colour" (order_return_items.exchange_product_id): which variants are offered, who may ask, where it is read
module: return_exchange
---

## What may a buyer wish on a return?
- Each line of the return form reads "Money back" (chosen first) or "Another size or colour" with a select of the product's other variants that can be bought now and their price difference. The wish is for the quantity returned of that line.
- It binds nobody: it changes nothing in the order, its invoice, points or stock, and no piece is put aside. Staff make the exchange order from it and may change the variant (`order-exchange-press.md`).

## Which variants are offered?
- The other products of the line's select product groups (`pg_return_exchange_sets()`), enabled, buyable now (`pg_return_exchange_buyable()`) and with stock left. The line's own product is no wish.
- A recurring product is offered only for a line whose own product is recurring (`pg_return_exchange_offered()`). Before (#22675), a refill bought once could be exchanged for the cheaper subscription's, and none started.
- A product without another variant shows no choice at all: its form is byte for byte as it was before.
- The server checks again on sending (`pg_return_exchange_check()`): a variant that sold out meanwhile, one of another product, and a wish on a line with quantity 0 are refused. Two lines wishing one variant are added up against its stock.
- The difference is the two variants' prices of today, public offers included, for one piece, in the order's currency; none is written when it cannot be priced.
- While the shop charges agreed ERP prices, the customer's own are weighed too (`pg_return_exchange_agreed()`, #22974): a firm that pays 80.00 for every size was asked 10.00 more for an XL. The account is the one the order names, else a member's own; a guest's order stays at the shop's prices.
- An order from a marketplace shows no choice: the marketplace runs its exchanges.

## Why does a counter sale's return not ask?
- Architect (2026-12-31): no exchange order is made for a counter sale, so its return asks for none. Before, the answer was kept and shown, but the Exchange card never came and the cashier could not see why.
- One rule, `pg_return_exchange_open()`, says no to a counter sale and a marketplace's order alike; the forms, the API, the check on sending and the card ask it. A wish sent anyway is refused (422 on `items`); one stored before is still shown.

## Who may set it?
- The buyer (`order_return.php`, storefront API), staff on Record a Return Request (`add_return.php`), and the API's order returns: `exchange_product_id` on an item, null for money back. Where returns are off for buyers staff still record the wish.

## Where is it read?
- "Wants instead: …" on View Return, in the products column of Returns, on the buyer's return card, in the API's answers and in the return webhooks' `items`.
- In the buyer's language on their page and in mails. A product deleted since reads "a product that was deleted".

## Where does the choice stand on a page?
- Classic order page: under the quantity box. Designed order page: under the line's name, part of the `__return_item_pieces_html` value, so designs saved before show it with no change. Staff form: on a row of its own under the line.
- The select is hidden until its row is chosen by one `:has()` rule printed once a form; no script. A browser without `:has()` shows the select at once.

## What does it cost?
- On a sandbox a form with no variant to offer reads 1 (site) or 3 (staff) queries more; one with 27 lines of a product with variants 7 to 9 more, +5 to +21 ms and about 25 KB. The count does not grow with the lines (a test holds it). Returns and View Return read 3 more, only when a wish is shown (confirmed 1, 2026-12-25).

## Which files?
- `includes/fn/return_exchange.php`, loaded where it is used, never by `functions.php`. Test: `tests/return_exchange_test.php`.

Related: [[order-returns-scope]], [[order-returns-pieces]]
