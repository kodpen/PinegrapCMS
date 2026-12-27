---
name: assistant-side-read-sum
description: A total over the rows of a list Pinegrap AI read ("the last 50 orders") is the site's own sum, per currency, over exactly the rows looked at; how refunds and cancelled orders count in it
---

## Who adds up the rows of a side read?
- The site (`includes/workspace/ai_side_read_sum.php`), never the model. Every money field the reader names in `fields` gets a sum and an average; a short list handed over at once gets them for all its money fields, the first 12.
- The request is told them in the site's words beside the counts (`ws_side_read_sums_told()`), and the reader with the end of the list.
- It adds stored hundredths by the currency's code. The written amounts would not do: USD and AUD can share a sign.

## Which rows does a sum cover?
- The same sum of the same rows, read again in a second pass for other fields, is told once.
- Exactly the rows looked at: handed out and answered by `note_found`. Rows still on the table, passed over by `skip` or behind the end are not in it. The sum says over how many rows it goes, and for a part that it does not cover the whole list.
- A field with a price finer than a hundredth has no sum, and that is said.

## Two currencies?
- Two sums, each with its code; they are never converted or put together.

## How do cancelled and refunded orders count?
- As under the total of the Orders list: every listed order is in it, a cancelled one too, and a refund stays in it. Beside the sum stand the parts by status, and how much was refunded and what is left without it (a refund counts up to its order's total).

## And a sum over a period?
- That is `read_report`: it counts all records, the side read only the rows it went through.

## How do the amounts reach the sum?
- `ws_ai_money_run()` puts them beside each row (`WS_SIDE_READ_AMOUNTS`) when the row has `whole_rows`, which only the reader's has; `ws_side_read_page()` takes them out again, so no model sees them. A request's own reads and the Site API answer as before.

## Why was it added?
- #21887: "the total of the last 50 orders" had no report, so the model added fifty amounts up itself.

Related: docs/memory/workspace/assistant-side-read.md, docs/memory/workspace/assistant-side-read-lists.md, docs/memory/workspace/workspace-ai-read-site.md
