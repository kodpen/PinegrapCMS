---
name: order-returns-set-kept-told
description: Who is told which parts of a returned set the buyer kept ("Kept by the buyer: 1 × Mug"): return e-mails, My Account, storefront API, order.return.* webhooks and flows, return invoice
module: returns_kept, return_pieces
---

## Which texts name the parts a buyer kept of a returned set?
- Every e-mail that lists a return's lines (refund, decision, request), My Account and the order page, the `__returns` widget: "Kept by the buyer: 1 × Mug" under the set, or "Nothing of it came back. Kept by the buyer: …" when all of it stayed. The return invoice says it in its line's text ([[order-returns-set-kept-amount]]).
- The storefront API's returns: `kept` of an item (`product_id`, `name`, `quantity`; empty for none).
- The `order.return.*` webhooks, and a flow started on one: `parts` of an item, as `GET /returns/{id}` gives them.
- Before #23018 the refund e-mail listed the set as if all of it came back, beside a refund that was less.

## Which function names them?
- `pg_return_kept_list()` writes "1 × Mug, 2 × Tea" for all of them, the return invoice included.
- `pg_return_rows_parts()` puts `parts`, `kept` and `kept_whole` on the lines of return rows, one read for all the returns given and one for the names of a return with a kept part. `pg_return_pieces_told()` makes the sentence.
- The names are those of the sale (`pg_return_kept_names()`), in the customer's language through `pg_return_kept_translated()`; the invoice keeps them as sold.

## When is nothing named?
- While staff have not said it: a request, an approval, a set received with its boxes left empty. No row in `order_return_item_parts` is "not said", never "all came back".
- `order.return.received` is announced after the goods are written, so its `parts` are filled. A counter sale's return is announced before its stock is written: its `order.return.requested` has none.

## What tells no contents at all?
- The recipe "goods arrived" of flows, SMS and WhatsApp: none of them lists a return's lines. The order screen's card counts the items only.
- The e-mails' bodies are written in code; no shop template has a placeholder for the lines.
- What a kept part takes off the refund is staff's figure: it is not in the customer's texts nor in the storefront API.

Tests: `tests/returns_kept_told_test.php`.

Related: [[order-returns-set-parts]], [[order-returns-events]], [[order-returns-panel]]
