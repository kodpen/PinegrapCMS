---
name: garden-landscaper-hunt
description: Bug hunt of a garden landscaper with two crews (2026-12-29), from the request with photos to the care contract, the seams between site, calendar, quote, job, money, contracts and shop; one fault fixed
---

## Which story was walked?
- A landscaper with two crews on a sandbox with the ERP on, in Chromium at 1440 and 390 px: a request, the visit, quotes, a job of three weeks with one excavator, a deposit, part invoices, care contracts from April to October, plants bought and used, galleries in two languages, the crews' week and hours.

## What was fixed? (PR #23198)
- Hours, a note and a checklist item sent again from a phone after a lost answer stood twice; so could a channel, a record or a customer's approval. The seven actions are on both lists of `panel-write-sent-again.md`.

## What read clean on the site and with the customer?
- The request form with a photo and a sketch: a refused send names the files to choose again, a good one keeps both private; its errors in German under `/de/`. The galleries and an album in both languages.
- The visit of a worker on leave: "No free time on this day", handed to the other one and moved. The excavator refuses a second crew on its day.
- A quote's link: changed while open, the signing is refused until it is read again; signed, declined, sent back for a change, run out; German for a German account.
- The survey after a visit marked Done: queued into the sending hours, answered on the phone, in the results.

## What read clean in the job?
- Tasks behind each other, a bar dragged onto a full day asks first, an ill worker and a holiday in the calendar.
- On a bad line: a photo in the channel and a guest's message sent again stand once.
- Two crews' hours to an invoice draft with a rate of one person's own: 2.25 h at 65.50 is 147.38, texts in the customer's language.

## What read clean in the money?
- A deposit on account, two part invoices at 19 % and 7 %, one payment over both, four plants given back: the statement ends at the 106.57 owed to the customer.
- 40 plants at 8.00 and 20 at 9.50 make an average of 8.50; 38 planted, 2 given back, 2 replaced at no charge, 2 back to the nursery: 20 left, each move at its cost.
- A care contract stopped after June and started again for September: nothing for July and August, nothing after its last day in October.

## What was left?
- A booking stands on its worker's own calendar and not on the Planning Board: eight hours on the excavator leave "Has room" there. As `workspace-bookings.md` has it.
- A task due on a holiday or a day off has no "due" mark in the Planning Board's week (`ws_plan_grid()`).
- Known and decided: no lines a customer picks in a quote (two quotes instead), no part held back, no job on an ERP invoice, so no figure of what one job earned; a moved task does not move those behind it.

## What was not walked again?
- Plants by size, arrival dates and an exchange in the shop: `garden-centre-spring-hunt.md`, `order-exchange-hunt.md`, `arrival-dates-hunt.md`. Hours of repeating visits: PR #23181.
- No mail was sent: the survey's and the quote's links were made on the sandbox. Trial: a site with a working SMTP account sends both and the links open.

Test: `tests/panel_sent_once_test.php`.

Related: docs/memory/workspace/panel-write-sent-again.md, docs/memory/workspace/building-site-hunt.md, docs/memory/erp/interior-designer-hunt.md
