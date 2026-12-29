---
name: first-n-rows-hunt
description: Bug hunt over every read cut at the first N rows (LIMIT, array_slice, a cap in the browser) that said nothing: sums, jobs, choices and lists mended, how, and what read clean
---

## When is a cap on a read right?
- When the reader is told how many of how many, the list is paged, a server search reaches the rest, a job goes on from there at its next run, or the number cannot be reached (languages, statuses).
- Trap: a job that skips rows in PHP after a `LIMIT` comes back to the same first N for ever. Put the rule into the SQL, or read on by `id > $after`.
- Trap: a filter in PHP after a `LIMIT` (rights, currency, returned) leaves the reader an empty or short list while more exist.

## What was wrong and how is it now? (PR #23434, `tests/first_n_rows_test.php`)
- Cash forecast: added 500 repeating invoices. `erp_invoice_recurrences($active, 0, $until)` reads all due by its last day; the Repeating Invoices screen draws 500 and says of how many.
- Receipt, "Allocate to open invoices": 200 oldest of any currency, then the currency filter. `erp_open_invoices()` reads on until 200 fit; the card says when more wait.
- Scheduled task e-mail with nobody named: 50 people. The whole team or channel now, through the mail queue above 50; 200 of more tasks are said.
- Quote follow-up tasks: 200 tasks that were not the job's own blocked the rest for ever (`erp_quote_followups_settle()`).
- Deleting a Workspace agent cancelled 500 of its open requests; all now, in batches.
- Feedback survey edit: 1,000 fields and 1,000 users by name, site members among them, so saving could drop the stored person. Fields of forms only; users are staff, Workspace users, users with edit rights and the stored ones.
- Support request made from a live chat: the first 500 messages; the whole chat now.
- Volunteer hours to approve: the 500 oldest rows were read, then those not waiting dropped. The rule is in `pg_volunteer_hours_queue_sql()`; 500 drawn, the count is whole.
- Daily digest's channel choice (200), a flow's form choice (300, before the rights), saved addresses at checkout (25): no cap.
- A campaign's recipients on Sends: 200 by id; the failed ones first and the count said.

## What is left?
- Fee product of a form (designer, first 2,000 products): a `bug` issue, it needs a searched picker.
- Lower, still cut silently: held supplier feed rows (500), event check-in list (200), marketplace pricing products and the file picker's first answer (1,000), WhatsApp offer and template choices, automatic messages' "today" (200).

## What read clean?
- ERP: export (says at 20,000), cheques, purchase orders, price lists, profitability, stock plan, drawer, quotes list, repeating expenses, account sync.
- Orders and shop: bulk orders, shipment labels, preorders, collections, product insights, delivery tower, order proofs reminder.
- Workspace: bulk actions, calendar, flow runs and counts, channel activity, channel memory, notices; the outbound API sync; API account, customer, report and privacy resources.
- Panel: site search, guests, import runs, translation screen, web application firewall log, user edit, stock locations.
