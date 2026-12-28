---
name: order-line-proofs-model
description: An order line's proofs (order_item_proofs, products.proof_required): versions, states, when a line or an order waits, the signed link, the switch "Needs a proof before it is made"
module: order_proofs
---

## What is stored?
- `order_item_proofs`, one row a version of one line's proof; `products.proof_required`, the switch; `order_items.proof_required`, the mark the line was sold with (step `upgrade_2026_11_0_order_item_proofs()`; `workflow/decisions-made-schema-109.md`).
- Owner (2026-12-25): the mark is kept on the order line, so a switch turned later touches new orders only. Older lines stay 0 and never wait.
- `pg_order_proof_mark_lines()` writes it at the start of `pg_order_complete_lines()`: checkout, a payment message, the counter, the API, a renewal. The marketplace import writes its orders complete: `mp_order_write()` inserts each line with its mark (`pg_order_proof_line_mark_sql()`), if the package was not sent yet; a later sync never writes it. A copy of an order is a cart and gets the product's mark of its own day.
- An order sent again (`follows_kind` `resend_*`) gets no mark (#22702): its goods had left once, and it was held for a second proof. An exchange gets it.
- `answered_by` 0 is the buyer, signed in or not; another id is the staff member who approved for them. Times are Unix seconds, 0 for not yet.

## How do I ask whether an order waits?
- `pg_order_proofs_of_orders($ids)`: each order's `waits` and its lines with `state`, `waits`, `marked`, `proofs` (newest first).
- A list's filter puts `pg_order_proof_waits_sql()` in its WHERE: the same rule in SQL; `tests/order_proofs_test.php` holds the two together over SQLite.
- States of a line: `to_send` (marked, nothing sent), `sent`, `changes`, `approved`, '' (no proof asked). The first three wait, while something of the line is left to send (`order-line-proofs-panel.md`).
- A cart and a cancelled order never wait; a line saved for later is no line. A line without the mark waits too once a proof was sent for it. The product's switch is never read here.
- `pg_order_proof_state_shown()` is a state's words on a screen: "Closed" for `to_send` and `sent` of a cancelled order or a line refunded in full (`order-line-proofs-refunded-line.md`).
- A booking's deposit order waits only while the booking is ahead: cancelled, no-show, done or over ends it (`pg_order_proof_booking_ahead_sql()`, #22671).
- A set (bundle) goes by its own mark, not by its parts'.

## How is a version sent and answered?
- `pg_order_proof_send()`: the next number, the open version (`sent` or `changes`) becomes `replaced`, an approved one stays. Two senders at once get two numbers.
- The file must be the proof's own: a file picked from Files is copied first (`pg_pfu_copy_file()`), as the evidence may not change and it is deleted with the order.
- `pg_order_proof_answer()`: once, the newest version only. The buyer needs a name, and words for changes; staff may only approve, with a note. Ten answers an hour a line.
- Both move `orders.last_modified_timestamp`, answer `ok`, `code`, `error` (a sentence), `proof`, and announce the event ([[order-line-proofs-api]]) alone: the caller checks the right first, then mails and rings the bell.

## What does the buyer's link carry?
- `line=<order item id>&token=…` (`pg_order_proof_link_query()`), an HMAC of the order, the line and the order's reference code under `pg_encryption_key_own()`. It is the same for every version, and `pg_order_proof_link_opens()` refuses it once the order is cancelled. No key of its own, no link.

## Where is the product's switch?
- Edit Product › After the sale › Proof, "Needs a proof before it is made", off for a new product. The products file has the column `proof_required`, the API and an assistant's proposal the field of that name (a proposal waits for a person), and a copy keeps it.

## What is open?
- `delete_order()` removes the rows and files; a marketplace line dropped alone leaves its rows until then, unlisted.

Related: docs/memory/commerce/order-line-proofs-api.md, docs/memory/commerce/order-line-proofs-buyer.md, docs/memory/commerce/order-line-proofs.md, docs/memory/commerce/product-form-uploads.md
