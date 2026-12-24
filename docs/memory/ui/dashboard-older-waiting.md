---
name: dashboard-older-waiting
module: older_waiting
description: The quiet line for orders not shipped and submissions not answered that are older than the dashboard's window (30 days, 24 hours): where it stands, what it counts, the list it opens
---

## What is the line?
- "12 older orders are not shipped either" and "85 older submissions are not answered": shown only when there are any, quiet (no tone, no count in a lane or a row), each a link to its list. #19154: after half a year away the To ship lane said "Nothing waiting from the last 30 days." while paid orders waited.
- Architect (2026-12-24): the 30 days (`pg_dashboard_ops_shipping_scope()`) and the 24 hours of the Reply row stay; the line names what is before them.

## What does it count, and which list does it open?
- Orders: the Orders list's quick filter "To ship" (`pg_order_list_quick_sql()`) on orders placed before the lane's window; the link opens that filter from the oldest one to the day before the window, so the list holds what was counted; it ends there and not today, or it would hold the lane's orders too. An unpaid bank transfer is not in it. An order sent in part under a tracking number reads Shipped on that list and is not in it, though the lane counts it while it is in the window.
- Submissions: `pg_submitted_form_list_unanswered_sql()` with the list's folder rule, submitted before the last 24 hours (`pg_older_forms_sql()`); the link opens "Not answered" with the chip "Older than 24 hours" (`recent=older`).
- The orders go through the whole history (about 2 s on 200,000 orders), so the main menu's To ship count is asked first (`pg_order_to_ship_menu_count()`, kept a minute): with nothing from before the window no second query runs. The answer is kept a minute in the session.

## Where does it stand?
- Under the To ship lane of the Operations Desk card and of the old dashboard's widget 9; under the rows of Next up, both lines. Next up without a row says "Nothing new is waiting for you." over them, not that nothing waits. The Form submissions card has no such line.
- Tests: `tests/older_waiting_test.php`.

## Who sees it?
- Whoever may open the list: the orders line behind the `shop` gate with shipping on, the submissions line behind `submitted_forms`, a user (role 3) counted over the folders they may edit.

Related: docs/memory/ui/dashboard-v2-ops-card.md, docs/memory/ui/dashboard-v2-queue-card.md, docs/memory/ui/submitted-forms-answered-filter.md
