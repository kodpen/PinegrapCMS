---
name: workspace-ai-read-site-orders
description: Pinegrap AI's read_site on orders reads them as the panel's Orders list opens (Complete or Exported, newest first) and says in a line which incomplete or cancelled orders it left out
---

## Which orders does a list read, and in which order? (bug #17369)
- As the panel's Orders list opens (`view_orders.php`): status Complete or Exported, newest placed first (`ws_ai_reads_list_view()` sends `status=complete,exported` and `sort=placed_desc` to `orders.list`). A status the model names replaces the status; the sort stays. The Site API's own default (every status, oldest first) is unchanged for Claude and apps.
- Before: the read sent no status and no sort, so "the last 5 orders" came back with orders not completed and the oldest first; on a test site the answer left out the newest row the person saw, without saying so.
- What the default leaves out is told: on the first page of a read without a status, a second read counts the incomplete and cancelled orders placed since the oldest row listed (any date when the list is whole), and the answer carries `left_out`, a line with the count and the newest one's number and status, which the model tells the person (`ws_ai_reads_left_out_query()`, `ws_ai_reads_left_out_note()`).
- The Orders list's period (the last month) is not applied: a read asks for a number of rows, not a period.

## Tests?
- `tests/workspace_ai_reads_test.php`: the query against the Orders list's default, a named status, the second read's query, and the line when the newest order is incomplete. No run against a database or a model.

Related: workspace-ai-read-site.md, workspace-ai-search-shop-records.md, workflow/decisions-made-product-140.md
