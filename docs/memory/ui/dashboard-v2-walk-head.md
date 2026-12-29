---
name: dashboard-v2-walk-head
description: Logic walk of the new dashboard's head (greeting chips and tiles, brief, shortcuts, System Status, Next up, 2026-11-29, PR #12535): what was walked, what was fixed, what went to the architect
---

## What was walked?
- The greeting's since-sign-in chips and four tiles, the brief, the shortcuts, System Status and Next up (`workflow/logic-walk.md`), on a sandbox with every count above zero: Ecommerce and Corporate presets, admin and a Manager, the shop and forms switched off, 1,440, 1,024 and 390 px.
- Each figure was clicked after working Next up's Ship and Reply rows first, since the orders and forms lists keep their filters in the session.

## What was fixed?
- Orders today tile and the "Orders · N" shortcut opened the bare orders list (a month, or whatever range the session kept: 3 counted, 6 shown). Now `pg_dashboard_v2_figure_url()` opens today's orders, and a shortcut showing a figure's number opens that figure's list.
- "N new orders" and "N new forms" chips sent only the dates, so a type, status, Not answered or last-24-hours filter left in the session hid counted rows (5 counted, 4 shown; 6 counted, 5 shown). `pg_dashboard_v2_counted_list_url()` resets them: orders `reset=true&status=placed&type=any`; forms every form, dates by submission, no search, Unread, Not answered, payment or 24-hour filter. The forms chip counts what visitors sent since #20580 (`greeting-forms-from-visitors.md`).
- "N tasks done" opened My Tasks on its open tasks, where no done task is shown. The chip opens `workspace_tasks.php?status=closed`; My Tasks takes `status=closed|all` from its address (`workspace.js`, `startTasks()`).
- Tests: `tests/dashboard_v2_figures_test.php`.

## What went to the architect?
- The Pending forms tile and "Forms · N" count what visitors sent in the last 24 hours, answered ones too, and open the list on them (`greeting-forms-from-visitors.md`); Next up's Reply row counts the not-answered ones. After a reply Next up says 4, the tile stays at 5.
- A comment count (the brief's "N comments waiting", Next up's Moderate, the Comments shortcut) opens the Comments list, which has no filter for comments waiting for approval.

## What was held and found right?
- Next up's rows (overdue tasks, critical SEO, not shipped, out of stock, Reply, accessibility) each open exactly their count. System Status: "+18 more · 4 warnings" holds 18 checks, 4 of them warnings. The brief's Overdue strip opens My Tasks' Overdue group.

Related: docs/memory/workflow/logic-walk.md, docs/memory/ui/dashboard-list-links.md, docs/memory/ui/dashboard-v2-queue-card.md
