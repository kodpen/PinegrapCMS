---
name: same-record-each-door-hunt-2
description: Tasks, pages, bookings, files, users, stock moves, ERP expenses, folders, menus and links made through each door: what differed, what reads clean, what differs on purpose
---

## What does this hunt ask?
- Whether a record is stored the same, and is followed by the same (log, search, cache, notices, counters, webhooks), whichever door made it. The first half took products, contacts, orders, gift cards, offers, submitted forms, ERP invoices and accounts, and calendar events.

## Which faults did it mend? (PR #23480)
- `page.created` came only from Add Page and the API, `page.updated` only from the API and the Workspace's changes: a webhook, a flow or a watch never heard of a page saved in the designer, on its form or on the page itself, nor of one an approved proposal or the assistant wrote. Each announces now (`workspace/workspace-flows-people-content-start-events.md`). A shared region saved on a page names no page.
- A task made with the status Done kept no finish time or finisher, so it stood outside every list that reads `completed_at`. `ws_task_finished_fields()` (`workspace/tasks.php`) gives both to `ws_task_create()` and `ws_task_set_status()`.
- A task a flow, a scheduled action or a template put in a board column was announced before it was placed, so the event named the first column. They hand `stage_id` to `ws_task_create()`, which places it before it announces.

## What reads clean?
- Tasks: recurrence copies, a board import, reordering, a task from a mail.
- Bookings: the panel, the API and the Workspace share the slot rules, `pg_booking_confirm()` and `pg_booking_move()`.
- Collection records: import, form and API give a reference code, an address name and the page cache mark.
- Users: panel, API, import and the member doors go through `pg_user_insert()`.
- Stock movements, ERP payments and expenses: one writer each. Folders, menu items and short links: the same create and delete.
- A flow's contact group step stores the same row and refuses a dynamic group.

## What differs on purpose?
- An import and a marketplace pull are quiet: no event a row.
- Files of a channel or a note announce no `file.created`: they are private, and the event would tell their names.
- `user.created` is the API's alone.
- A Workspace change's audit line is written centrally (`ws_change_write()`), so its writers write none.
- The panel's booking form also writes a Site Log line; the others leave the audit line only.
- A marketplace order gives no receipt, points or campaign (`commerce/marketplace-order-import.md`).

## What was left?
- Order lines pulled from a marketplace carry no `preorder_date`; `pg_preorder_line_store()` runs only in the site's checkout. Read in code, not tried.
- A menu item deleted in the Workspace with items under it: whether each of them gets an audit line was not tried.

Related: docs/memory/core/contact-identity-doors.md
