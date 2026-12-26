---
name: law-office-hours-hunt
description: Bug hunt of a law office's quarter (2026-12-25, #20680): private matter, name check, deadlines, billed hours, a returned invoice, erasure
---

## Which story was walked?
- Three lawyers, two trainees and an office manager without a shop, on a sandbox in the zone Europe/Berlin: a matter as a private channel tied to a current account, a trainee added and taken out, a deadline over Easter and the change to summer time, hours on tasks billed at 19 % beside a court fee at 0 %, a retainer, four disputed hours, a client who is erased, an archived matter.

## What was fixed (#20680)?
- Hours of an issued invoice given back whole stayed on it for good; the card said nothing. It now says "… was given back with a return invoice", and "Undo the tie" frees the time of each line given back whole (`ws_task_time_line_returned()`); a line given back in part keeps its hours. Cancelling the return after its hours went on a new invoice bills them twice.
- The German panel writes "1 Std. 30 Min." and refused it typed; "1h30", "2 heures" and "2 horas" too (`ws_task_time_parse()`).
- A search for "WEISSGERBER" did not find "Weißgerber", in the Workspace, the records or the panel lists: `workspace-search-words.md`.
- "/task … next Monday" typed on a Monday was due that day, "next" left in the title: `workspace-command-live-line.md`.

## What read clean?
- Every `ws_` panel action, the panel's view and edit screens and Pinegrap AI's search functions, read as a colleague outside the matter: no name, file or task of it. A plan item of the Calendar is seen by the team, as decided.
- A guest's page names no other channel, task or file mentioned in its room.
- "1 day before" over the change to summer time; a reminder to two people, one on leave.
- Quarter hours, a rate per line, tax on hours alone, the PDF; a retainer over two invoices, a return of four hours, and the account's balance after them.
- Erasure keeps the invoice's number and sums and empties the name; the matter's unbilled hours can still be billed.
- Names with Turkish letters in any case, "Ozturk" for "Öztürk".

## What was left?
- The rate for each person and the client's list of hours came later: `hours-draft-rate-per-person.md`, `erp/erp-hours-list.md`. "Oeztuerk" does not find "Öztürk".
- Twenty minutes and four hours at 240.00 come to 1,039.99: the quantity has four places.

## What was not walked?
- The booking and its payment, the form with two files, the signed power of attorney (`commerce/booking-visitor-hunt.md`, `designer/signature-fields-hunt.md`), a leaving lawyer, a mailbox, a sent mail or push, an assistant's own answer.

Tests: `tests/law_office_hours_test.php`.
