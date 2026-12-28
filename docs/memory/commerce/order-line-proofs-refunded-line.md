---
name: order-line-proofs-refunded-line
description: What becomes of a proof once its order line was refunded or returned in full: the page is read-only, a version and an answer are refused, the label "Closed"; which lines stay answerable
module: order_proofs, order_proofs_buyer, order_proof_panel
---

## What becomes of the proof of a line refunded in full?
- Architect (2026-12-28, #22452): a line refunded or returned in full closes its proofs as a cancelled order does. Read at the time from the refunds and returns (`pg_order_proof_line_given_back_sql()`), no state and no column of its own.
- `pg_order_proof_line()` and each line of `pg_order_proofs_of_orders()` carry `given_back`. A new version, the buyer's answer and staff's approval are refused with the code `given_back`; nothing is announced, mailed or rung.
- `proof.php` says "This item was refunded in full, so its proofs are closed.", shows the versions and has no form. Unlike a cancelled order's, the mail's link still opens it, and the file.
- "Closed" stands for `to_send` and `sent` on View Order (no buttons), both order pages and `state_label`. The APIs answer 409 `order_line_given_back`; the storefront's `can_answer` is false.

## Which lines stay answerable?
- One that was sent, and one given back in part, or sent in part and the rest refunded: a reprint may need its proof. Such a line may still not wait (`pg_order_proof_line_done_sql()`, `order-line-proofs-panel.md`): two different questions.
- Refunded and returned units are not added up, as a return's refund may stand in both.

Tests: `tests/order_proofs_test.php`, `tests/order_proofs_buyer_test.php`.

Related: docs/memory/commerce/order-line-proofs-model.md, docs/memory/commerce/order-line-proofs-panel.md
