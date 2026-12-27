---
name: assistant-search-counts
description: What search_records says of how many records there are: count is the whole number, shown the page's size, and when the number is not known (#21869)
---

## Is the length of a page ever told as a count?
- No. Asked "how many products are there", Pinegrap AI said 10 where the site had 130: `count` was the page's length (#21869, PR #21884).
- `count` is how many there are. A cut list says `shown` beside it, or `shown` and `more` alone when the number is not known. `ws_search_count_told()` (`ai_search_counts.php`) writes the three shapes; every new list the model reads goes through it.

## When is the whole number counted?
- In a plain search with one kind, only when the page came back full and was cut: a short list is its own count.
- Under the same conditions and reader's scope as the list, `ws_ref_search_where()`: a record the asker may not see is never in the number. Kinds whose rights are asked row by row (not in `ws_ref_search_scoped_kinds()`) and the search of all kinds say `shown` and `more`.
- Filtered orders and products and the mail list count in their own query, under the list's WHERE.

## What does it cost?
- Measured on 2026-12-27, 100,000 products and 100,000 orders, list alone against list with count: products 246 and 267 ms, products with a word 266 and 335 ms, orders 6 and 41 ms, orders by date 4 and 43 ms.

Related: docs/memory/workspace/workspace-ai-search-shop-records.md, docs/memory/workspace/assistant-side-read.md
