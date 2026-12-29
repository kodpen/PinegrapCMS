---
name: courier-practice-coop-unwalked-hunt
description: Bug hunt (2026-12-29) of what the courier, locksmith, practice and cooperative walks left: a signature at the door, a paid link, van stock, booking questions, a recall, a board member
module: form_view_signature
---

## What was fixed? (#23276)
- A signature in an e-mail or on a visitor's own confirmation page was an empty picture frame, as the drawing opens only to whom the site shows the record: it reads "Signed" there, or how it was signed (`pg_form_view_signature_text()`).
- History of a collection item marked a field "Changed", and kept a revision of a save that changed nothing, when only the line ends differed (CRLF of a browser, LF of an import): `pg_record_revision_line_ends()`.
- The quantity column of Stock Movements and of the product screen's last moves was headed by the button's word in Turkish: "Quantity change".
- A booking's notes and mails read "Is it urgent?: Yes": no colon after a label that ends in a mark (`pg_booking_widget_answer_lines()`).

## Which lines were walked?
| Line | Result |
|---|---|
| 1. Photo and signature at the door: form, card, submission, e-mail, print | fixed: the signature's words |
| 2. Invoice paper by the customer's link, payment link paid by card, opened again | clean |
| 3. Hours and fuel as expenses | clean |
| 4. A stock place for each van: transfer, job, count | fixed: the heading |
| 5. Erasure of people with contacts, invoices, submissions, files | clean |
| 6. Booking with questions, History, digest, dashboard cards | fixed: the colon, the line ends |
| 7. Recall by e-mail and text message | clean |
| 8. Guest bookkeeper, a board member who steps down, a refused application's fee, a member who died | clean |

## What was tried in 7 and 8?
- Text messages, provider stood in for: a number that failed with 503 went through a minute later; one who answered STOP between the two tries got nothing. The sender and a manager read the figures, a marketing colleague without the right does not.
- The guest reads, votes and opens the channel's file; the file's address is closed without the guest's session and a used link opens nothing.
- Hand over the work moves the open tasks, also after the account is disabled. A disabled account is signed out at once; its votes, messages and files stay. Taken out of a private channel, a person opens neither its file nor its poll, keeps the task still assigned, and the one who removed them is told so.
- A share given back and taken again on two heirs' accounts: balances 0.00, 250.00 and 250.00, the deceased's statement shows both moves. A disabled account's password mail is not sent.

## What is absent by design or not built?
- An ERP invoice has no card payment and a payment link no QR code; expenses name no customer or project; a count counts all places together; enquiries keep no History (collection items only).
- Erasure is of a person: a company's account stays with its invoices.
- A share does not pass between accounts (`erp/erp-held-deposit.md`). A newsletter still goes to a disabled account's address: staff take the contact off the lists (`erp/funeral-home-hunt.md`).

## What was left?
- A text campaign that failed for every number shows counts and no reason on the campaign.
- Edit Submitted Form says "[Unknown]" as the last editor after the visitor's own payment.
- The starter design's header is 433 px wide on a 390 screen.
- The digest's rows were read by a script for each person, as the letter itself needs an assistant: a manager gets the unread forms, others and a disabled account nothing.

Tests: `tests/form_view_signature_test.php`, `record_revision_history_test.php`, `stock_moves_hunt_test.php`, `booking_widget_test.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/locksmith-night-hunt.md
