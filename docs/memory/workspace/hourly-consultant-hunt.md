---
name: hourly-consultant-hunt
description: Bug hunt 2026-12-23: hours recorded on Workspace tasks and billed from the ERP (task_time.php): what a billed hour comes to, which hours the draft form reaches, a cancelled invoice
---

## How do hours on tasks become an invoice?
- A channel whose customer is an ERP current account: Summary tab, "Time spent" card, "Create an invoice draft" (`ws_task_time_invoice()`): the billable, unbilled rows between two days, one line a task, or one a task and person where their rates differ (`hours-draft-rate-per-person.md`). The rows take the draft's id (`ws_task_time.invoice_id`) in the same transaction, so an hour is on one draft only.
- A fixed fee and expenses passed on are lines typed on the draft. A retainer with hours carried over is kept by hand: the product has none. The customer's list of hours: `erp/erp-hours-list.md`.
- "1.50" or "1,5" typed as a duration is refused, never read as 1:50; "1.5h" is 90 minutes (`ws_task_time_parse()`).

## What was fixed (PR #19132)?
- An hour split over three tasks was billed as 0.99: `ws_task_time_hours()` rounds to four places, those the invoice line stores. The channel's decision line keeps two.
- A line taken off the invoice left its hours tied to it, free for no later invoice once it was issued. A line now carries `task<id>`, or a key of the task and one person, in `erp_invoice_items.source_line` (`ws_task_time_line_key()`; a purchase order's key there is hexadecimal; `erp_source_line_task()` in `includes/erp/source_line.php` tells the two apart, and `erp_api_invoice_line_order_key()` keeps the mark out of the API).
- The card names the time without a line and "Undo the tie" frees that time alone, on an issued invoice too (`ws_task_time_lineless()`).
- A cancelled invoice stood on the card as one that holds; it now reads "cancelled", with a note that its time is not billed until the tie is undone (`ws_task_time_invoice_state()`). The question for a draft warns that the draft keeps its lines.
- The form opened at the month's first day, so time written late for last month stayed out: it opens at the oldest unbilled day (`ws_task_time_form_from()`).
- A person ahead of the site was refused their own today: the last day allowed is the later of the site's and the reader's (`ws_task_time_last_day()`), and the drawer and the timer write the reader's day. The API's create route still refuses a day after the site's.
- The rate's box names the home currency, which the draft is always in, also for an account kept in another.

## Why do held hours not come free by themselves?
- Freeing them is a person's press ("Undo the tie": staff, or the person who made the invoice, `hours-draft-customer-text-and-tie.md`) in all three cases: a line taken off a draft, a deleted draft, a cancelled invoice. On an issued invoice the press is refused for hours whose line is on it.
- A purchase order's lines come free by themselves when the invoice is cancelled, as nobody types them again by hand. Hours are often typed again on another invoice by hand; freed by themselves they would be offered, and billed, a second time.
- So they have to be seen: the invoice's row on the card says they are not billed, and the draft form names their count and time (`ws_task_time_held_note()`). The card lists the latest twenty invoices and every older one that holds such time.

- A line given back whole with a return invoice frees its hours too: `law-office-hours-hunt.md`.

## What does the mark on a line not cover?
- An invoice none of whose lines carries a mark says nothing: drafts made before #19132, a draft whose lines were all replaced, or one whose lines were sent again over the API.

## What read clean?
- The same hours never go on two drafts; issuing keeps the invoice's id and its hours; an entry on an invoice cannot be edited; a timer over midnight or the month's end keeps the day it started.
