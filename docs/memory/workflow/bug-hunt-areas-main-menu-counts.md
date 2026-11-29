---
name: bug-hunt-areas-main-menu-counts
description: The bug hunt of the main menu's counts (MB1-MB4), night of 2026-11-29: the Forms count kept for one person, the Workspace row's hover after a repaint, what read clean
---

## What was the area?
- Named by the architect for the night of 2026-11-29, area 1 "main-menu-counts": MB1 to MB4 of the main menu counts, after one of them stopped every panel page (#12342). The counts and open-row marks in `includes/fn/output.php`, `includes/workspace/nav.php`, `includes/fn/order_list.php`, `includes/fn/form_unread.php`, `assets/js/workspace_side.js`; a role without the module and a site upgraded half way.
- Read from the code and the unit tests, no database and no browser run.

## What did it fix?
- The Forms count kept in the session for a minute named no person, and Log in as user keeps the operator's session: the user signed in saw the operator's unread count and Unread period until the minute ran out. The kept count now carries `user` and `pg_form_unread_kept()` counts afresh for anyone else (`tests/form_unread_test.php`).
- The Workspace list repaints the Workspace row's red pill when the count changes on a Workspace screen (`paintRowBadge()`), but it left the hover sentence the server wrote, and a pill it added had none. It now writes "{var:1} new item(s) for you" (`side_row_new`) with the number it shows (`tests/workspace_side_row_badge_test.php`).

## What read clean?
- Every count is read inside its row's gate, so a role without the module or the right never runs it: Forms (FORMS and role below 3 or the forms right), Orders and Products (`USER_MANAGE_ECOMMERCE`), ERP, Workspace (member), Automation flows (`pg_flows_user_may()`), e-mail (Incoming e-mail tab).
- Half-upgraded schema: Orders guards `orders.paid_at` and the parcel columns, Forms guards `notification_reads` and `target_user_id` and its query fails without stopping the page (`db_q()`), the e-mail, flows and Workspace counts ask their tables first. The ERP count asks no table, but `config.erp_enabled` and `erp_invoices` come in the same step (2026.4.4).
- Every count calls only functions of files `functions.php` loads or `require_once`s first (`main-menu-products-out-of-stock.md`); the Orders and Forms counts kept a minute, the Workspace count on `ws_inbox`'s `idx_user`.
- The open row: `$active_menu` against the row id, Incoming e-mail 27 or Communication 9, the Flows screen lighting its own row with the list shut; the list's active tiles (`navActive()`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/main-menu-counts.md, docs/memory/ui/main-menu-forms-unread.md
