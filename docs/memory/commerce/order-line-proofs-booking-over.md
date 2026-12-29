---
name: order-line-proofs-booking-over
description: What becomes of a proof once the booking whose deposit the order is was cancelled, not kept, done or has passed: it waits no more, the page is read-only, no version and no answer is taken
module: order_proofs, order_proofs_buyer, order_proof_panel
---

## When is a proof closed by its booking?
- When `bookings.order_id` names the order and the booking is `cancelled`, `no_show` or `done`, or its `end_at` has passed: `pg_order_proof_booking_over_sql()`, read at the time. No state and no column of its own, so a booking moved to a later day opens the proof again.
- One condition for both questions: the line waits for nobody (badge, lists, reminder, #22671) and its proofs are closed (#22891). Before, only the first was asked: the buyer of a cancelled sitting was still shown "Approve", and read that the piece was being made.

## What does closed mean?
- The same as for a line refunded in full (`order-line-proofs-refunded-line.md`): `pg_order_proof_line_closed()` gives the reason, `given_back` first, then `booking_over`; `pg_order_proof_buyer_rows()` hands it on as `closed`.
- `proof.php` says "The booking of this order was cancelled or has ended, so its proofs are closed."; the mail's link, the file and the words stay readable. Both order pages say "Closed" for a line that waited and link with "See the proof".
- A new version, the buyer's answer and "Approve for the buyer" are refused, from a page opened before too; View Order draws no buttons. The APIs answer 409 `order_booking_over`; the storefront's `can_answer` is false.
- Erase personal data no longer names such a proof as one waiting for the person's answer (#23212, `core/erased-public-addresses.md`).
- "Edit the answers" on View Order asks for no new version of such a proof after a save; it did, though none can be sent (`pg_order_line_answers_proof_open_state()`, #23223).

## Does it change the customer's own cancel?
- No: a booking's deposit is never cancelled on the order's page (`customer-cancel-proof-approved.md`).

Tests: `tests/order_proofs_buyer_test.php`, `tests/order_proofs_test.php`.

Related: docs/memory/commerce/order-line-proofs-model.md, docs/memory/commerce/order-line-proofs-refunded-line.md
