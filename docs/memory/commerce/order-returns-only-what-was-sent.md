---
name: order-returns-only-what-was-sent
description: How many of a line a customer may ask back while the order goes in parts: at most what was sent, less returns and refunds by lines; what staff are told instead; where nothing is recorded
module: return_sent
---

## How many pieces can a customer ask back?
- At most what left the shop, less what returns hold and what a refund by lines gave back of the sent ones (`pg_return_sent_left()`, `includes/fn/return_sent.php`). Before, 60 ordered and 36 sent let the customer ask for 40 (#20742).
- One place gives the limit: `pg_return_order_lines()` without `$staff`. My Account's designed and classic order page, the storefront API, and `POST /orders/{id}/returns` and its MCP tool with `customer_rules` read it, and it is asked again under the order's lock when the request is saved.
- A piece both on a return and in a refund by lines is taken off once: returns that paid money, plus the larger of the other returns and the refund by lines (as `pg_credit_points_units_back()` counts).

## When is there no limit but the line's quantity?
- When no unit of the address is recorded as sent, or the reader does not know (`units-to-send.md`). A shop that records nothing reads there as "known, 0 sent": taking that as the limit would refuse every buyer of it. The rule on the ship date stays (`order-shipped-from-facts.md`).
- Lines without an address: a counter sale's goods, tickets, downloads.

## What does the customer read?
- "36 of 60 sent" under the product, only when the two differ. A line with nothing to ask for says why: "Not sent yet", "Already refunded" or "Already in a return".
- Designs saved before have both: the system puts them in (`pg_sw_order_return_none_wire()`), the sentence through `__return_item_pieces_html`.

## And staff?
- Not limited: a return may be recorded before the goods left. Record a Return Request and the return's screen say "36 of 60 sent"; while a return is open and holds more than was sent, its screen says that what was not sent needs no return and can be refunded on the order, the latter only where the order's screen has a refund for its payment (#23271). "Refund Without the Goods" stays offered.
- The Site API without `customer_rules` is staff's door: not limited either.

## What of a set, and of half pieces?
- A set is one line and counts in whole sets, as its shipped quantity is typed (its kept parts by the piece: [[order-returns-set-kept-part-later]]); a set whose parts went apart counts once staff type it.
- Quantities are whole numbers everywhere: "1,5" is refused with a sentence.

Tests: `tests/returns_only_sent_test.php`.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/order-returns.md, docs/memory/commerce/order-returns-without-goods.md
