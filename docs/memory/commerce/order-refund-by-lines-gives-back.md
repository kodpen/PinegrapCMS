---
name: order-refund-by-lines-gives-back
description: What View Order's refund by lines takes back, as a return's refund does: folder access, membership days, gift cards of the lines; the refusal for a used card, the box's lines, what is noted
module: order_refund_rights
---

## What goes back with the money of a line?
- Folder access and membership days, for both ways, by one function: `pg_order_refund_rights_back($order_id, $quantities, $return)` in `includes/fn/order_refund_rights.php`. It takes only units no refund gave back before (`pg_event_tickets_refund_units()`), so a unit refunded by lines and then recorded on a return with 0 is taken once.
- What an order still holds counts both ways: `pg_credit_points_order_refunded()['returned']` is the units of paid returns plus the larger of the units refunded by lines and those of returns recorded with 0 (`pg_credit_points_units_back()`). A cancel, a restore and the buyer's other orders read it.
- Rule: `workflow/decisions-made-product-372.md` (architect, 2026-12-25). Lines refunded before it keep what they kept; they count as given back, so a later cancel takes nothing for them.

## And a gift card the line sold?
- Only the refund by lines meets one: a return never holds a gift card line (`order-returns-scope.md`).
- As many cards stop as the line has cards beyond the units it keeps, at most the units refunded (`pg_order_refund_cards_pick()`). Cards still valid go first, the last unit first. A card not made yet needs nothing.
- A card is used when its balance is below its amount. When the unused cards of the line do not cover the units, the refund is refused with the used card's name: code `gift_card_spent`, field `lines`, on the screen and in the API (409).
- The chosen cards are locked with the checkout's own lock (`gift-card-use-at-submit.md`) and read again; they expire before the payment service is asked and get their date back when it refuses or gives no clear answer. A lock not had in time: `gift_card_busy`, nothing sent.
- The card gets a note line and its waiting e-mail stops. An unclear refund settled as paid is not refused for a used card (`order-refund-attempts.md`). The refund row's notes name the cards (`gift-cards:12,15`), before the `lines:` marker, whose SQL reader takes the rest of the note. A restore of the order leaves those cards expired.

## What does the refund box say?
- One line for each folder, the membership and each card the chosen lines take back, from the preview (`erp_refund_preview`, `data.back`); no line when nothing goes. A used card holds the button with the refusal.
- An amount names no line and takes nothing back; the box says so when the order gave something. Given as an amount, all of the money cancels the order, which takes everything back ([[order-refund-cancels]]).
- An invoice whose lines do not match the order's: nothing can be told apart, nothing is taken, and the box says it.

## What does a return of the same pieces suggest?
- Nothing more for them (`pg_return_units_open()`, `went` of the plan, #22680): `untried-shop-work-hunt.md`.
- A return whose exchange order was cancelled keeps what that order had of it (`pg_order_return_freed_worth()`, #24099). Before, a unit refunded on the screen after the cancel came off the next return and off the freed one: of three units at 105.23 the buyer got two paid.

## And the stock?
- The units not sent go back on sale: `order-refund-stock.md`.

Tests: `tests/order_refund_rights_test.php`, `tests/refund_follow_ups_test.php`. Related: docs/memory/commerce/order-returns-refund.md, docs/memory/commerce/order-cancel-folder-access.md, docs/memory/commerce/order-cancel-membership-days.md, docs/memory/commerce/order-cancel-gift-cards.md
