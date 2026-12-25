---
name: order-line-proofs-model
description: An order line's proofs (order_item_proofs, products.proof_required): versions, states, when a line or an order waits, the signed link, the switch "Needs a proof before it is made"
module: order_proofs
---

## What is stored?
- `order_item_proofs`, one row a version of one line's proof; `products.proof_required`, the switch; `order_items.proof_required`, the mark the line was sold with (step `upgrade_2026_11_0_order_item_proofs()`; `workflow/decisions-made-schema-109.md`).
- Owner (2026-12-25): the mark is kept on the order line, so a switch turned later touches new orders only. Lines from before the step stay 0 and never wait.
- `pg_order_proof_mark_lines()` writes it, once, at the start of `pg_order_complete_lines()`: checkout, a payment service's message, the counter, the API, a renewal, a fee. A copy of an order is a cart and gets the product's mark of its own day.
- `answered_by` 0 is the buyer, signed in or not; another id is the member of staff who approved for them. Times are Unix seconds, 0 for not yet.
- That a line or an order waits is stored nowhere: it is worked out at every reading.

## How do I ask whether an order waits?
- `pg_order_proofs_of_orders($ids)`: each order's `waits` and its lines with `state`, `waits`, `marked`, `proofs` (newest first). Every badge and answer reads this one.
- A list's filter puts `pg_order_proof_waits_sql()` in its WHERE: the same rule in SQL; `tests/order_proofs_test.php` holds the two together over SQLite.
- States of a line: `to_send` (marked, nothing sent), `sent`, `changes`, `approved`, '' (no proof asked). The first three wait. Words: `pg_order_proof_state_label()`.
- A cart and a cancelled order never wait; a line saved for later is no line. A line without the mark waits too once a proof was sent for it. The product's switch is never read here.
- A set (bundle) goes by its own mark, not by its parts'.

## How is a version sent and answered?
- `pg_order_proof_send()`: the next number, the open version (`sent` or `changes`) becomes `replaced`, an approved one stays. Two senders at once get two numbers (unique key, up to three tries). It runs a transaction of its own, so call it outside another.
- The file must be the proof's own: a file picked from Files is copied first (`pg_pfu_copy_file()`), as the evidence may not change and it is deleted with the order.
- `pg_order_proof_answer()`: once, the newest version only. The buyer needs a name, and words for changes; staff may only approve, with a note. Ten answers an hour a line.
- Both answer `ok`, `code`, `error` (a sentence), `proof`. They check no right and tell nobody: the caller checks first, then mails, rings the bell and announces.

## What does the buyer's link carry?
- `line=<order item id>&token=…` (`pg_order_proof_link_query()`), an HMAC of the order, the line and the order's reference code under `pg_encryption_key_own()`. It is the same for every version, and `pg_order_proof_link_opens()` refuses it once the order is cancelled. A site without a key of its own makes no link.

## Where is the product's switch?
- Edit Product › After the sale › Proof, "Needs a proof before it is made", off for a new product. The products file has the column `proof_required`, the API and an assistant's proposal the field of that name (a proposal waits for a person), and a copy keeps it.

## What do the later steps find open?
- The marketplace import writes its orders complete, without `pg_order_complete_lines()`, so its lines get no mark yet.
- `GET /orders`, the orders file and the buyer's pages do not show the mark; the personal data export reads `order_items.*`, so it holds it.
- `pg_file_open()` does not know the proofs' files yet, nor does Files' "Where is this used?".
- The erasure, the export and the privacy inventory do not name the table yet; `answer_name`, `answer_note` and `note` are personal.
- Neither writer moves `orders.last_modified_timestamp` (`pg_order_touch_sql()`): needed once `GET /orders/{id}` shows the proofs.
- `delete_order()` removes the rows and files. A marketplace line dropped alone leaves its rows until then; no reader lists them.

Related: docs/memory/plans/order-line-proofs-rules.md, docs/memory/commerce/product-form-uploads.md
