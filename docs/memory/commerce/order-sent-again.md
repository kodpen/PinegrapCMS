---
name: order-sent-again
description: Send again on View Order: which lines of a delivered order may be sent again at no price, what goes along, its papers, the mail, who may make it and what the button costs
module: order_send_again, order_send_again_make
---

## How is a parcel sent again?
- "Send again" in the three-dots menu of View Order opens a dialog: the delivery (only when there are several), its lines with a quantity box each, the reason, the address read-only with "Change". The press makes an order at no price and opens it.
- The new order names the one the button was pressed on (`orders.follows_order_id`) and the reason (`orders.follows_kind`: `resend_broken`, `resend_lost`, `resend_wrong`, `resend_other`). One order may be sent again more than once.
- `includes/fn/order_send_again.php` reads and draws, View Order loads it; `order_send_again_make.php` checks the sent form and makes the order, loaded only by the press. The order itself is written by `order_follow.php`. Which order follows which is named by `order_follow_names.php` (`order-follow-named.md`).

## When is it refused?
- A marketplace's order (`marketplace_order_map` or the order's type), an order that is not completed, one whose customer was erased, one nothing was shipped of. The button is not drawn and the server refuses.
- A line's most is what was sent: `shipped_quantity` where somebody recorded it, otherwise the quantity less the refunded units once the delivery's goods left the shop. Earlier orders sent again do not lower it: the second parcel can break too.

## Why are a gift card, a ticket and a download not in it?
- A gift card and a ticket are codes sent by e-mail: the issued one still works, and a second order would issue another of value. Their lines are listed with that reason and a closed box.
- A download or a service belongs to no delivery, so it is not listed.

## What goes along with a line?
- The answers of its product form. With a form per piece (a name engraved on each cup) staff tick which pieces, as many as the quantity.
- A changed address drops the first delivery's own form answers: they were given for the old address.
- No new proof is asked for its goods; staff may still send one ([[order-line-proofs-model]]).

- A set goes out with what the first order was sold with, also when the shop swapped a part since (`pg_bundle_items_to_send()`, `bundles.php`). Before #22675 it took today's contents: the slip named another shade and its stock went down. An exchange takes today's.

## Why does a double press make one order?
- The form carries the newest order that already followed (`send_again_seen`). The press takes a named lock on the order, compares, and opens the order made since instead of making another.

## Where are the reason's words kept?
- In the new order's staff note (`pg_order_staff_note_add()`), which View Order shows, and in the Site Log line and the audit trail. `orders.notes` is the BUYER's own text and is printed to them, so nothing internal goes there. The words are asked only for "Another reason".

## Which papers does it get?
- A delivery note. No invoice waits for it: `erp_order_kept_out()` answers `sent_again` for a `resend_*` order (SQL twin `erp_order_sent_again_sql()`), so lists, counts and the automatic invoice pass it by. An exchange (`exchange`) is a sale and is not kept out.
- "Issue the Invoice" on the order's documents card still works by hand.

## Where is the cost of the goods sent again read?
- In Profit and loss, in the line "Goods sent again": `erp/erp-profit-goods-sent-again.md`.

## What does the customer get?
- One mail in the order's language: these goods of order # come again, nothing to pay, a link to follow the parcel. Not the order receipt.

## What does the button cost?
- The dialog is drawn only when asked for (`&send_again=1`, or a refused form). Drawn closed it cost 30 queries on every order; the row alone costs 3 and 0.7 KB (measured 2026-12-26).

Tests: `tests/order_send_again_test.php`, `tests/erp_books_start_test.php`.

Related: docs/memory/commerce/order-follows-counts.md (take-backs and counts), docs/memory/erp/erp-books-start-date.md, docs/memory/commerce/README.md
