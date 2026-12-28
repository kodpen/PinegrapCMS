---
name: assistant-record-numbers
description: Every reading of an assistant that names an order, invoice, quote, purchase order or receipt by its id gives the number beside it, where the asker may see that record
---

## How does an assistant know the number of a return's or a gift card's order?
- `order_number` stands after `order_id` in every answer of `search_records`, `read_record`, `read_site` and `read_module`: `"order_id": 1015, "order_number": "1729"`. A row that names its order by the tag alone (a return found by a search) gets it too.
- `ws_ai_record_numbered()` in `includes/workspace/ai_record_numbers.php` walks the finished answer and reads the numbers in one query a kind of record. A number the answer has already stays.
- Before #21785 a return, a gift card, a subscription, a cart quote and others gave the database id alone, and the assistant told it as the number: "Order 1015" is another customer's order.

## And in an assistant job?
- The text a job's request starts from (a list's record, Pinegrap AI's and Claude's; an answered question's; the second assistant's) names an order by `order_number` and gives the amounts of its Payment card, then says that the record keeps more: `ws_ai_record_text()` in `includes/workspace/ai_record_note.php`, over the functions of `read_record`. A cart reads "none, it is a cart".
- No minor units there: a turn's text holds what the record's screen shows.
- A list goes over form records, pages, comments and addresses not found today, so the order's part shows in an answered question and a review.

## And in the record route Claude reads?
- `workspace.claude.record` answers `order_number`, `amounts` and `note` beside `fields`; null, null and the note for a record that is no order. The route's own permission is unchanged: whoever may not read the order gets 404 (tried 2026-12-27, sandbox).

## Which records are numbered?
- `order_id`, `invoice_id`, `parent_invoice_id`, `quote_id`, `purchase_order_id` and `gives_back_receipt_id` (`ws_ai_record_number_names()`). A new id of a numbered record is a line there.
- Null: the record is gone, or has no number (an open cart, a draft).
- A note and a row of a Data table are left alone: their names are people's own words.

## Who is told it?
- Whoever may read that record by its tag (`ws_ai_readable_types()`): the person's right and the application's permission. Somebody with the accounting right alone reads an invoice's `order_id` without the number.

## What of the Site API?
- Its answers are unchanged: `GET /returns`, `/gift-cards` and `/subscriptions` give `order_id` without the number, also to Claude over MCP.

Related: docs/memory/workspace/assistant-record-figures-not-read.md, docs/memory/workspace/workspace-ai-read-site.md
