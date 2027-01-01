---
name: late-steps-hunt
description: Bug hunt (2027-01-01) of the update steps 11.0.458 to 11.0.469 on a filled site of 2026.4.10: consent on old orders, form widgets, profiles as flows, contact numbers, cuts; one fault fixed
module: form_widget_settle
---

## What was wrong? (#24194)
- Step 11.0.467, cut while it completed one page's form, left that page half done for good: the e-mail text without the new field, a form made but in no list. One page is now one transaction: `designer/form-widget-pages-completed.md`.

## How was it walked?
- Tag v2026.4.10 with the Turkish starter, filled through its own functions (`upgrade-test-from-tag.md`): orders with and without the tick, counter and marketplace sales, carts of 4 and 30 hours, eight campaign profiles, eight pages with form widgets. MariaDB 10.11 and MySQL 8.0.46 (its defaults, strict), PHP 8.6, local mail sinks, later days with `faketime`.
- To date one process's database clock: `SET GLOBAL init_connect='SET timestamp=…'` (not for a user with SUPER). `php job.php --now` skips the job's pause at its start.

## Whom may the shop write marketing mail to after the update?
- 11.0.466 changed counter sales alone: a site of 2026.4.10 has no exchange, order sent again or renewal. An order placed at a checkout keeps its answer, also where the buyer opted out since.
- That harms nobody: no send reads `orders.opt_in`. Campaigns, left-cart mails and flows read the contact; the order column goes to MailChimp (which asks the contact too), the order filter, report and export. No contact changed.

## Did the forms come out right?
- Widget alone, in a component, in a component of a component, twice on a page, beside a nested one, on a draft page: each took a visitor's answers after the update; before, nested ones kept none and a changed one refused for a question no longer drawn. A nested form on an `/en/` page too. Old answers stayed.

## Was each campaign e-mail sent once?
- Left cart with a follower a day later, over the day of the update and two days on: each person once, nobody who refused got the commercial one. A profile whose text holds the cart's link and has a BCC stays a profile and mails as before. A profile for a sent form: once, from its flow.
- A converted flow deleted for good in the database, or its start box replaced: when the steps run again the profile becomes a second flow, paused, which mails nobody. In the bin it is not made again. Left so: the database looks the same after an old dump was put back (`core/campaign-profile-switch-mark.md`).

## What else read clean?
- Contact numbers: the last contacts deleted and the counter set back, an old order still naming one: the next number is above it. Six processes making ten contacts each at once: 60 numbers, none twice.
- A database stopped at 11.0.457 and one from 2026.4.10: same schema and rows but for clock values. Steps run twice: one marker row more.
- SIGKILL after each kind of write from 11.0.458 on, 46 and 32 times in one chain (MySQL once): the data of an uncut run, row numbers aside.
- The update screen and its notes, at 1,440 and 390 px, against what the steps did.
- Return period (11.0.463): a delivered old order follows the setting, 60 days, 14 again, 90; an order completed under 60 keeps 60 when the shop goes back to 14.

## What was read only, or taken from earlier figures?
- A renewal's link (11.0.462), invoice lines (11.0.465), a kept part's units (11.0.468): new columns no old row fills. Time and free space of 11.0.458, 11.0.460 and 11.0.461: `order-amounts-bigint-step.md`, `columns-open-issues-step.md`, `visitors/page-clicks-by-record.md`.

## What was not tried?
- On MySQL, the days after the update; a mail of a profile "Product ordered" from a real order; dark colours of the update screen; a site with more than about 9,000 pages showing a form (their list does not fit a `config_text` row, so a later pass would start anew).

Related: docs/memory/release/updated-shop-old-data-hunt.md, docs/memory/release/day-after-update-hunt.md, docs/memory/platform/updated-shop-after-29-december-hunt.md
