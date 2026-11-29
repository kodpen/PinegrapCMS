---
name: daily-work
description: Plan (owner 2026-11-28, polls 264, 265, 267 to 269): "Mark as shipped" on an order, the shipping e-mail, stock from the dashboard, "Write a post", the new dashboard for all; steps DW1 to DW5
priority: 6
---

## What is asked?
- Owner (2026-11-28): the everyday jobs of the ease-of-use study. Decided: `workflow/decisions-made-product-123.md`. Drawn, with where each job stops today and the code names: `ui/daily-work-drawing.md`, boards B and C.
- Job 3 (answering a form) is `form-reply.md`. Each step's detail: `daily-work-steps.md`.

## What must it never do?
- Add a table or a column, or run a migration step; edit a starter dump (`workflow/decisions-made-data.md`).
- Change a running site: an upgrade adds or enables no e-mail profile and switches nobody's dashboard.
- Change what Save, a field or "Mark Shipped Selected" writes (`commerce/order-screen-redraw-rules.md`); offer "Mark as shipped" where the bulk action would skip the address.
- Say the customer is told when no profile can send.

## How is each screen put together? (board B)
- Shipment card (`view_order.php`): under Tracking Numbers a quiet "Mark as shipped" with the help "Saves today as the ship date with the tracking numbers and stays on this order." Save stays the one filled button.
- Under the button one line: "The customer gets the shipping e-mail." with the address, or the warning "No shipping e-mail is set up: the customer will not be told." and the link "Set it up" (Automatic e-mails).
- The confirmation of "Mark Shipped Selected" promises the e-mail only where it will be sent; else the same warning and link.
- "All Out of Stock Products": Inventory Quantity after Price. "Running low" joins the views, offered while a low-stock threshold is set.
- "Write a post": the Add Submitted Form screen with the form chosen; its heading is the form's name and "New".
- A person added on a new installation opens the built new dashboard; nothing on it is drawn anew.

## Which steps? (tests red first)
- DW1 (M) orders: "Mark as shipped", the line under it, the bulk confirmation.
- DW2 (M) products: the column, the view "Running low", quick edit on from the dashboard.
- DW3 (S) blog: which form is the blog's, the shortcut, the heading.
- DW4 (M) new installation: the dashboard on for everyone, the "Order Shipped" e-mail. After the first day (landed, `ui/first-day.md`): the same file, `install/index.php`.
- DW5 (S) close-out after DW1 to DW4: the lasting facts to `commerce/` and `ui/`, `ui/daily-work-drawing.md` and the hand-over's line corrected, this file and `daily-work-steps.md` deleted.
- DW1, DW2 and DW3 touch different files and may run side by side.

Related: docs/memory/plans/daily-work-steps.md, docs/memory/plans/form-reply.md, docs/memory/ui/first-day.md, docs/memory/ui/daily-work-drawing.md
