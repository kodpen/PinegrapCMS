---
name: law-office-seams-hunt
description: Second bug hunt of a law office (2026-12-29), the seams from a form with papers to an advance over three invoices, .ics, API, MCP and erasure: no fault found, what was not tried
---

## What was fixed?
- Nothing: no fault was found. The first walk is `law-office-hunt.md`.

## What read clean, tried on a sandbox?
- A visitor's form with two papers, sent in a browser: the submission, its contact and both files arrive; the files lie in the private form folder and an outsider is sent to the login. Sent within seconds it is refused, and the message names the files to choose again.
- A booking without a deposit, made and moved over the API: a move onto a hearing's hour is 409 `slot_taken`, the old hour is free again, the mail names the new day, hour, zone and place.
- Hearing, visit, two days of leave and a timed deadline: each lawyer's `.ics` holds the own items, in UTC, with the right end day. A moved deadline and hearing take their reminder with them.
- An advance used up over three invoices; hours of two lawyers at two rates, a fixed fee and a court fee without tax on one invoice with 9/10 withholding; part payment, one hour given back by a return invoice, second payment. Balance, aging, VAT report, profit report and hours card agree.
- On a draft the allocation, receipt and return are refused with their reason; a line without a price is refused at issue.
- The overdue list names the one late invoice, with the money on account taken off (`money_left`).
- A paper replaced while its approval is asked: the history lists the earlier version.
- The assistant outside the private channel, over the API and MCP (tasks, channel, messages, hours, search, my day): nothing of the matter. The Work Calendar's visit shows without the client's name (`workspace-visit-contact.md`).
- The digest lists what is overdue or due today; the next day's deadline comes by its reminder.
- Export and erasure of a person with bookings, account, invoices and an approval: the dry run is the real run, coming bookings are cancelled, invoices keep number and sum, `names_left` names the channel and the site log.
- MCP as a lawyer gives the same aging, invoice, hours, tasks and plan as the API.

## What was only read?
- A task template with dates counted from the hearing's day; a client writing and sending files as a guest (`customer-guest-project-hunt.md`).

## What was not tried?
- The guest's own signature: the request was made, the sandbox sends no mail, the decision stayed open. So a new version after a finished signature is not walked here.
- The portal, a share link to a client (the link made here serves agent channels only), the shared meeting room, the assistant's own answers, a paid booking (the first walk did it).
- The Workspace and accounting screens in a browser; a mail, card, SMS or e-document service.

Related: docs/memory/workspace/law-office-hunt.md, docs/memory/workspace/law-office-hours-hunt.md, docs/memory/workspace/customer-guest-project-hunt.md
