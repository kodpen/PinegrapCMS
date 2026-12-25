---
name: waf-log-unread
description: Firewall Log (view_waf_log.php): a read the database failed or cut off shows a notice and dashes, never zeros, an empty period or an all-clear
module: waf_log_list
---

## What when the database does not finish a read?
- Symptom fixed (issue #17654): a summary query that failed (a statement time limit) showed 0 on every card and "No firewall events were recorded in this period." over a full log. Now a notice above the cards says "The database did not finish reading these records.", each figure is a dash, and the list is still read; its own count says whether the period is empty.
- The same notice, and a dash in the card, for Possible False Positives and Active Automatic Bans; without every sign read, the banner no longer says that none of the flagged addresses is a real person, and a failed `MAX(log_id)` is no error page. A failed list counts toward the notice and shows a dash in its card ([[log-screens-one-notice]]); scrolling batches and the Excel export refused a failed read already.
- `$unread_notice` is made after the last of these reads: made earlier it would stand on every visit (`tests/waf_log_screen_test.php`).

Related: docs/memory/ui/waf-log-paging.md, docs/memory/ui/performance-log-screen.md
