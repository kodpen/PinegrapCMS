---
name: assistant-record-figures-not-read
description: read_record names an order's subtotal, discount, shipping, tax and fees beside its total, and every record's answer says that it is not all the record keeps and which tool reads the rest
---

## Which amounts does an assistant read of an order?
- Those of View Order's Payment card, in its currency, beside `fields`: `subtotal`, `discount`, `shipping`, `tax`, `total` and `refunded_amount` always, also at zero; `surcharge`, `gift_card_discount` and `installment_charges` where the order has them. `ws_ai_money_record()` in `includes/workspace/ai_money.php` reads the stored columns, those of `api_order_money_fields()`; nothing is worked out again.
- An order refunded by a void or "Mark refund as processed" keeps no amount: `refund` says "refunded in full" there and `refunded_amount` is left out, as "$0.00" read as not refunded (PR #23985).
- An order whose prices hold their tax says it as its screen does: `tax` is written by `pg_order_tax_words()` ("$8.80 included") and `prices_include_tax` is true.
- Before #21780 only the total and the refund came along, and the assistant told a shipping price of 24.90 as "the order keeps no shipping".

## What does an answer say about what it leaves out?
- `note`, on every record `read_record` answers with no note of its own: it is not all the record keeps, the rest is read with the tool and kind named (`read_site` orders, `read_module` invoices ...), and what was not read is told as not read, never as not kept.
- `ws_ai_record_note()` in `includes/workspace/ai_record_note.php` writes it. The tool is named only where the request has it: an assistant job and the daily digest have neither tool and get the sentence without one.
- The store's own readers get it for `gift_card`, `commission` and `cart_quote`; `return` and `subscription` answer the API's whole record with their own `note`. A gift card's note names no tool: an assistant's key is made without `gift_cards:read`.
- It stands in the tool's result: the fixed system text has a ceiling.

## Does the tool named hold the missing amounts? (tried 2026-12-26, sandbox)
- Yes: invoice, quote and purchase order `totals` (subtotal, discount, tax, withholding, for an invoice also paid and open), a receipt's `unallocated` and `settlements`, an account's `balance`, an expense's net, tax and total. An expense and a purchase order are no kinds of `read_record`: only `read_module` reads them.
- The record route Claude reads (`workspace.claude.record`) and the texts an assistant job starts from give the amounts and the note too (`assistant-record-numbers.md`).

## How does a new kind get its tool named?
- By a line in `ws_ai_record_read_elsewhere()`: the record's tag => the tool and its kind. The test fails on a kind the tool's catalogue does not have.

Related: docs/memory/workspace/assistant-money-told.md, docs/memory/workspace/workspace-ai-read-site.md, docs/memory/workspace/assistant-tool-answer-size.md
