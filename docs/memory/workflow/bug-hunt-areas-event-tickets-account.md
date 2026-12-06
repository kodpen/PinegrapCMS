---
name: bug-hunt-areas-event-tickets-account
description: Bug hunt of the My Account tickets section (2026-12-06): "1 tickets" and a nameless row once the product is deleted fixed; what read clean and what was left
module: widgets_event_tickets
---

## What was the area?
- The my account widget's tickets section in `includes/fn/widgets_event_tickets.php`: the member's orders holding tickets, the signed link to `tickets.php`, section `tickets`, flag `has_tickets`, list `account.tickets`. Earlier hunts of tickets: `bug-hunt-areas-event-tickets.md`, `bug-hunt-areas-walk-in-tickets.md`.

## What was fixed?
- An order of one ticket said "1 tickets" in the section and in `__tickets_count_label`: it takes `{suffix:1}` now, as the tickets page and mail do.
- A ticket whose event and product were both deleted gave its order a row with an empty name. The query falls back on the order line's `product_name`, as the tickets page does.

## What read clean?
- Only the signed-in member's orders (`orders.user_id`, a guest order has 0 and is never read); no row without the tickets key; the token is the page's own HMAC (`pg_event_tickets_link_token()`).
- Cancelled orders and returned units stay listed with "None valid" in gray, so a member sees why a ticket no longer opens the door; the switch turned off still lists tickets sold before (`event-tickets-page.md`).
- Newest first by order date then id, 50 orders at most; names, order number and date escaped once in the section, once by the list pass; dates by `date()` in the site's zone and `pg_sw_default_date_format('date')`, numbers only in every language.

## What was left?
- The designer twin `_sdAccountTicketsHtml()` prints whatever sample label it is given; its starter sample was not changed (outside the file).

Related: docs/memory/commerce/event-tickets-page.md, docs/memory/workflow/bug-hunt.md
