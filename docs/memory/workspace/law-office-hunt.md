---
name: law-office-hunt
description: Bug hunt of a law office at the end of the year (2026-12-28), from the consultation to a client's erasure: no fault found, what read clean, what was not tried
---

## Which story was walked?
- One sandbox site with a partner (Manager), a young lawyer (contacts of one group only) and a bookkeeper (ERP right), a person and a company as clients. Every record of the company client carried its own mark in its text, and each narrow user's answers were searched for the marks.

## What was fixed?
- Nothing: no fault was found.

## What read clean, tried?
- Consultation, over the site's own requests: a deposit booked as "pay on arrival" is a request, Payment Received confirms it and invoices the order; the customer's cancel says the deposit does not come back by itself; order cancelled, refund marked: the booking's page reads "Deposit refunded". A booking moved from 31 December to 4 January: page, mail and `.ics` agree.
- Who sees the company client's records: about 10,000 panel requests each and all Workspace actions, writes too, with the records' ids, as the young lawyer, the other client and a visitor (as the company client itself the actions alone, only their answers looked at). Nothing of theirs was read, and no row of it changed, but what every member reads: the Work Calendar's visit (`workspace-visit-contact.md`; the client's name stays hidden) and a plan shared with the team.
- The assistant's tools (`search_records`, `read_record`, `read_site`, `read_module`) for the young lawyer and the bookkeeper, with the partner's run as the proof that the search finds the marks: only what each may open. A task in a private channel is not found even for the partner until the channel is opened to Pinegrap AI: a rule, not a fault.
- Money: quote, advance, invoice with withholding 9/10 and court costs without tax, part payment, credit note; then in January a receipt, a credit note for the December invoice and a new invoice. The statement's closing at 31 December is the opening of 2027 and the account's balance; the numbers start again at 1 for each series.
- Hours of 28 December to 4 January as two drafts with two rates: right hours, periods and due dates.
- Deadlines: reminders at 16:00 and 23:30 on 31 December each went once, overdue told once; month end, weekly, every second week and yearly repeats name the right next day; no second copy while the first is open (`ws_recurrence_run()`).
- An outsider's approval link takes one answer; the second changes nothing. The letter and page say "[File]", the file is not opened there.
- Hand-over: the task without a channel moved; those of a private channel the editor is not in, and the visit of a client the colleague may not open, stayed with their reason.
- Export and erasure: the company's export holds its records; the erasure keeps the ERP account and invoices of a company, a person's account is replaced; a search of the whole database for their names, addresses and number found them nowhere else but in the site log's user column (`personal-data-export.md`).

## What was only read?
- Cash checks, settlements, aging, held money, the booking deposit's refund and the ISO week uses.

## What was not tried?
- A card payment service, an e-document provider, SMS and the screens in a browser.
- A client sending papers through the form: the answer and file were written straight into the tables.
- A reader in another time zone (PR 22625 holds that hunt).

## Which second walk was made (2026-12-29)?
- The seams the first walk left: a request through the site's own form with papers, a file of tasks from a template whose dates hang on the hearing, papers signed and then replaced, an advance over three invoices beside hours at two rates and costs without tax, the shared calendar over `.ics`, and the same questions over the API and MCP.

Related: docs/memory/workspace/law-office-hours-hunt.md, docs/memory/erp/erp-on-behalf-hunt.md, docs/memory/commerce/booking-deposits-hunt.md, docs/memory/workspace/employee-leaves-hunt.md
