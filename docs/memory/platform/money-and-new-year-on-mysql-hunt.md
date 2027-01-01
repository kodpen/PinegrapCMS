---
name: money-and-new-year-on-mysql-hunt
description: Bug hunt of refunds, renewals, the assistant box, the newest work and the update on MySQL 8.0, 8.4 and 5.7 (2027-01-01): what was walked, fixed and left; how every function with SQL is run
---

## Do refunds, renewals and the newest work run on MySQL?
- Yes: on 8.0.46, 8.4.6 and 5.7.44 they answer as on MariaDB 10.11, but for one request (below).

## What was fixed (#24249)?
- The exchange rate a new invoice asks for (`get_erp_rate.php`) for a day that is not in the calendar (31 February typed as its date) ended in "Query failed." on MySQL 8; 5.7 and MariaDB found no rate. `pg_currency_rate()` checks the day now. The published 2026.4.10 has it.

## What was walked on all four, and the same?
- A stand-in for Stripe (accepted, refused, pending, gave less, answer lost, settled later by asking): a refund by lines and by amount with the ERP on and off, of the whole order, a return's first refund and its rest, by hand, a cancel; the answers of the API and the rows of five tables.
- Eleven subscriptions and their charged renewals: refused, pending, no answer and settled later; skip, unskip, change, pause, cancel, a bulk change and a bulk skip; folder rights and a membership.
- The box "Complete with an assistant" with a stand-in model: one job and a list, its changes applied, dismissed, undone.
- 2,378 addresses of the panel and the site, 2,113 API reads; contacts merged, three persons erased.
- On 8.0 alone: 5,173 API calls, 238 panel forms and some 3,000 addresses with a day that is none. On 8.0 and MariaDB: every `*_job.php` twice on each of two days, the clock of PHP and the server moved.
- Every statement added since the hunt of December was read. Of 417, at least 315 ran; the plain ones left over were only read.
- The update from 2026.4.10 with its 300 tables filled (some 38,000 rows), on all four: the same tables as a new installation and the same contents to the row, twice run too.

## How is every function with SQL run?
- A script loads the site, guesses each argument from its name (`$order_id`, `$rows`, `$now`), and calls each of the 10,138 functions under `includes/` that hold a query in a process of its own, inside a transaction that is rolled back, with the code mounted read-only. 40 s a server; the answers of two servers are compared by function. Functions that write files, call out or commit are left out.
- It says where the servers differ, not that a caller can get there: 40 functions fail on MySQL 8 alone, all over a day that is none. No form, address or API call above brought one to 39 of them.

## What differs and is no fault?
- Rows with the same sort value (`product_ids`, `group_ids`), a list grouped without an order that code reads by its key, `000000` after a whole number.

## What was not tried?
- A real payment or model service, iyzico and PayPal, the payment pages in a browser, a large shop's speed on 8.0, MariaDB 11.

Related: docs/memory/data/december-on-mysql-hunt.md, docs/memory/platform/mysql-updated-site-trial.md, docs/memory/data/date-column-empty-comparison.md
