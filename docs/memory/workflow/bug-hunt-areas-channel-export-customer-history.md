---
name: bug-hunt-areas-channel-export-customer-history
description: Bug hunt of the Workspace channel export and the channel's customer history (2026-12-05, #13579): the three export faults fixed, what read clean, what was left
---

## What was read?
- `includes/workspace/channel_export.php`, `workspace_channel_export.php` (Markdown and print page), `includes/workspace/customer_history.php`, its API route (`ws_api_channel_customer_history()` in `api_customer.php`), the panel action `ws_channel_customer_history` and the card's History part in `workspace_customer.js`, with `tests/workspace_channel_export_test.php` and `tests/workspace_customer_history_test.php`.

## What was fixed?
- Print page: a poll's question with `&`, `<` or `>` showed as `&amp;`: the drawn HTML was stripped but its entities were escaped again. Now decoded before `h()`.
- Range: on a day the clocks change the last day ended an hour early or ran an hour into the next day (`+ 86399`). Now it ends at 23:59:59 on the clock.
- Files list: only the channel's newest 300 file messages were read, then cut to the range, so an older range or a channel with more files lost the rest. Now `ws_channel_export_file_rows()` reads them page by page within the range, at most 5,000.

## What read clean?
- Export: the reader's gate (direct messages refused, `ws_can_read_channel()`), the 5,000 limit with discussions counted, the page-by-page reading from the newest with file groups made whole (no message twice), deleted and hidden messages left out, task lines and hidden tasks, poll and approval lines, the file name and its two `Content-Disposition` names, the audit line.
- Customer history: rights per source and the API's narrowing, every source's `before` and `limit + 1`, the forms horizon, the cut that never ends a page inside a second, `ws_ref_sources()` keyed by id for the task assignees, notes and rows through their own access checks, the panel's "Older" paging.

## What was left?
- The Decisions part still reads the channel's newest 300 decisions (`ws_channel_decisions()`, messages.php) before the range cut; a channel with more loses the oldest in an old range. Not changed: the reader is shared with the info panel.
