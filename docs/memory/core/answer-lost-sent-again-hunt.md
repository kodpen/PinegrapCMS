---
name: answer-lost-sent-again-hunt
description: Bug hunt of a write whose answer was lost and that is pressed again (2026-12-29): shop, ERP, mail, bookings, site forms, flows; the faults fixed, what read clean, what was left
module: form_saved_once, form_reply, auth, volunteer_programmes, feedback_sends
---

## How was it walked?
- A sandbox with the ERP, Chromium at 1440 and 390 px: Playwright's `route` fetches the POST and then aborts it, so the server has done the work and the browser shows its error page. Then Back (or the screen opened anew), the same values and the same button.
- Rows of all tables and the mails were counted after each press.

## What was fixed (#23257, then the issues it left)?
- E-mails screen: a new mail, a mail answer, a WhatsApp and an SMS answer went out twice. They now carry a `send_key` (`workspace/panel-write-sent-again.md`).
- ERP: an invoice, quote, purchase order, receipt or statement mailed from its own screen went out twice; a cheque was entered twice, with its movements; an account was opened twice, from its form and from the quick window; a scanned line of a stock count was added twice.
- The reply on a submitted form was mailed twice.
- A stock transfer moved its units twice (#23312); a visitor notification reached every subscriber twice (#23311).
- Two requests at one moment made two members (and two contacts), two volunteer applications, two survey rows: check and insert now lie inside one named lock.

## Which way does a form take that ends on its own screen?
- `pg_form_saved_once_answer('<screen>', $run)`: `$run` does the work and gives its message; the same key with the same values gives the kept message without running it.
- Forms that lead to a saved record keep the three calls of `pressed-twice-hunt.md`. Requests from a script use `send_key`.
- On purpose twice stays possible: a freshly opened form has a new key. Two scans of 3 add 6.

## What was tried and is clean?
- Shop: a return, a staff note, shipped quantities, bulk "payment received" (each payment carries the amount shown).
- ERP: a return, a reconciliation, cheque steps, bank lines, quote to invoice.
- Workspace: a note from a message finds the first note.
- Site: two sign-ups and two applications at one moment, after the fix.

- Site forms by a visitor (with and without a fee) and by staff, one with a photo: the second press says "This form was received already, so nothing was sent again.", one record.
- To try a form with a file, cut the connection in a proxy: `route.fetch()` drops the file's contents.

## What was only read and looks clean?
- A counter sale (#22872), store credit (`find`/`keep`), Edit Booking, a guest's booking (`pg_booking_confirm_repeats()`), an event's notice, a flow's "Run" (`start_token`), an invoice of a task's hours, a scheduled message, a mail resent, order proof, a survey's answer (it updates its row), a new user (the username is taken).
- A quiz and an application are site forms: `designer/custom-form-sent-once.md`. An event's place goes to the cart, where adding again is a normal act (`platform/visitor-slow-connection-hunt.md`).

## What was left?
- Issues: a cart quote (#23313), a batch of key codes (#23314), a forwarded message, "Remind me" and a new flow (#23315), a booking service, a volunteer programme and its shifts, a queue place and a stock count (#23316).
- Harmless twice: the accountant pack, a campaign's test mail.
- Not seen to fail: `stock_notify.php` looks for a waiting row and then inserts without a lock; two requests at one moment could leave two rows and two mails.
