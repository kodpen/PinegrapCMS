---
name: order-returns-pieces
description: Which of several personalised pieces of a line a return means: order_return_items.pieces, who ticks it, who is asked, whose texts are shown and what an erased customer leaves
module: return_pieces, return_exchange_press, customer_order_switches
---

## Which piece of a line does a return mean?
- `order_return_items.pieces` (TEXT, step 11.0.381, #19160) keeps the numbers of the pieces (`form_data.quantity_number`) as a list, "1,3". NULL: not said, as in every return recorded before the column.
- TEXT, not VARCHAR(255): a line of 100 pieces is 291 characters, and orders from before that limit may hold more.
- `includes/fn/return_pieces.php` alone reads and writes it: `pg_return_pieces_list()`, `pg_return_pieces_text()`; `pg_return_pieces_lines()` gives lines their `forms`, `texts` and `pieces_held`.
- Before, a customer sent one of three engraved cups back and the shop learned which one when the parcel arrived.

## What is refused, and who is asked?
- `pg_return_pieces_check()`, for everybody: a piece the line does not have, a piece another open or paid return holds (`pg_return_holds_goods()`; goods given back to the customer are free again), more pieces than come back.
- A customer, or an app held to `customer_rules`, who leaves pieces open is refused with "tick which pieces come back"; staff may leave it open.
- When every free piece comes back they are written without asking. Ticks with the quantity box at 0 or empty count as that quantity.
- A line is never asked about when it has no form, one form for all its pieces, or more pieces than forms.
- Within the 60 seconds of a repeated form, another ticked piece is another return, not a repeat (`pg_return_pieces_differ()`).

## Where are the pieces ticked and named?
- Ticked: the customer's form (classic page `pg_return_form_html()`; the designed order page, where the server adds the ticks to designs saved before), Record a Return Request, and "Pieces that come back" on the return's screen, open until the refund (`pg_return_pieces_save()`, with an audit line).
- Named: the customer's list, the return's screen, the return e-mails, and `piece_answers` of the personal data export. A form shared by all pieces shows its text and nothing to tick.
- The markup token is `__return_item_pieces_html`. A `*_html` token may not stand in a condition (`pg_sw_cond_denied_tokens()`): with one, the ticks vanished from the page without an error.

## Whose are the texts?
- The customer's: they stay in `form_data` alone and show only to who sees the order's product form. Erasing them leaves "Piece 2".

## What reads the pieces?
- The refund of an event ticket line voids the tickets named (`event-tickets-returns.md`); the `order.return.*` events carry `pieces` beside `quantity`, null while not said (`order-returns-events.md`).
- An exchange order carries the texts of the pieces that came back (`pg_return_exchange_press_lines()`, PR #22702); before, always those of the line's first pieces, so the third name was exchanged for a shirt with the first. While none is said it is the first ones no other return means (`pg_return_exchange_press_pieces()`): a second wrong size of one line got the first name again. Name them under "Pieces that come back" before the press.
- Staff may name the tickets of a line that has no product form (`order-returns-without-delivery.md`); a customer is still asked only about pieces with a form.

## What does the external API do with it?
- `POST /orders/{id}/returns` takes `pieces` in an item (the `unit` of the line's answers) and OrderReturn gives it back, null while not said. The texts are not repeated: they are the line's answers in `GET /orders/{id}`.

Tests: `tests/return_pieces_test.php`, `tests/customer_order_switches_test.php`.

Related: docs/memory/commerce/order-returns.md, docs/memory/commerce/order-returns-customer.md, docs/memory/commerce/personalised-goods-hunt.md
