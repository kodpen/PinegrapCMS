---
name: locksmith-night-hunt
description: Bug hunt (2026-12-28, #23097) of a locksmith open day and night: the 23:50 call, the job on a phone, money at the door, a free second visit, a property manager; fixed, clean, left, not walked
---

## What was fixed? (#23097)
- A tagged submission's card and `{{form_fields}}` wrote a date as "2026-12-28": `workspace/form-card-file-and-signature.md`.
- Submitted Forms' search box found a caller's number only with the spaces the visitor typed: `ui/phone-search-places.md`.
- The staff's e-mail about a customer's message named no request, and every one had the same subject: `designer/comment-email-subject-names-record.md`.
- Record a Payment to a customer said "The supplier will give it back": `erp/erp-held-deposit.md`.

## What read clean?
- The call form at 390 wide, its confirmation, both e-mails, the task an automation flow makes, the bells; the task handed from one fitter to another; start, a note kept while offline, a photo, done.
- A sale from the phone with a night price and a part, its receipt, the invoice; the call-out fee given back: return invoice, payment out of the till, account 0.00, statement and its PDF.
- A guarantee visit at 0.00 on the order, invoice and account.
- The earlier job found by the phone number in Add Order, Ctrl+K, Contacts and the account pickers.
- A call cancelled by the customer's message, the status and the answer on the customer's page and by e-mail.
- Calls of one property manager on one account: the same balance on the account, contact, aging, invoices, orders, dashboard and statement PDF.
- Midnight in the site's zone: an order of 23:50 and its invoice stay on the 28th, one of 00:00 on the 29th; the task reads "1 day overdue"; a receipt taken the next day is in "In today" and on the till.
- The orders, order, task, invoice and account screens in English: no Turkish left but the site's own data.

## What was left?
- A counter sale of 0.00 speaks of a payment to take: #23115.
- Wishes, not faults: the fitter's task is not told when the customer cancels its tagged request, and its card shows four fields, so the address is one tap further; a phone number in a task's text is no call link.

## What was not walked?
- A payment link or a QR code at the door (#22993 held those files), a stock place for each van (`commerce/` stock-two-places hunt), the calendar's bookings (held by #22973 and #22979), twelve buildings (three calls were sent), SMS, signatures, the customer's pages in English.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/laundry-van-hunt.md
