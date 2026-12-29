---
name: practice-forms-recall-hunt
description: Bug hunt of a dental practice (2026-12-29): one health form followed through every screen as each colleague, the half-yearly recall campaign, a dentist who leaves; fixed, clean, left
module: email_campaign_create
---

## Which story is walked?
- What the walk of a dental practice (#23156) left open: a patient's health form with a file and a signature, read by staff of different rights; the recall sent to a contact group filled by rules; a dentist who leaves with bookings ahead. Walked on a sandbox at PR #23218.

## What was fixed?
- New Campaign answered "Please select at least one recipient." when groups were marked Include but nobody in them could be sent to (all opted out, erased or without an address). `pg_email_campaign_no_recipients_text()` (email_campaign_create.php) now says which: "The contact groups chosen hold no address this campaign may go to.", "Nobody who got the campaign chosen can be sent this one.", and the old text only when nothing was chosen. Test `tests/email_campaign_form_test.php`.

## What was found and left to an issue?
- The signature evidence receipt says "Guest" for a signer whose account was deleted, and "—" for a file upload that was sent: #23250 (the file was held by other PRs).

## What read clean about the health form?
- Rule: a submission's answers and file are read by who may edit the folder of the form's page and holds the forms right; roles above User read all.
- Followed as a desk, a marketing colleague, a manager and a guest: Submitted Forms, the submission and its file by address, the contact's screen, the panel search and Ctrl+K, the bell, exports of forms and contacts, a channel's event line, card and export, API and the read-only MCP tools with each person's key, the signature receipt, a reply to the patient.
- A guest of the channel reads the submission's tag as "Form" alone.
- A flow's or a scheduled action's `{{form_fields}}` and `{{trigger…}}` are filled with its owner's rights: the desk and marketing get no answer (the desk, holding the forms right, the submission's number).
- A submission deleted takes its answers, its signature and both files with it.

## What read clean about the recall?
- A rule group, planned and sent: the opted out, the opted out between planning and sending, the erased, the one without an address and the one who booked since get nothing; an address shared by mother and child gets one message, and its opt-out covers both.
- One-click unsubscribe and the preferences page, with and without an account; the campaign's list shows sent and delivered as they were.

## What read clean about the dentist who leaves?
- Disabling the user names what stops and what stays (bookings, tasks, applications) with links; the delete question names them again.
- The booking widget offers only who is left (390 px, a visitor books); the calendar address answers 404.
- Edit Booking says the staff member is deleted and offers the move. A disabled member's reminder still names them until the booking is handed over; after a delete the waiting reminder is refreshed without the name. Tasks show "Former member", the channel says that they left.

## What is left?
- Not walked: the answers in the assistant's own chat (needs a model key), printing, the public site search, saved views, the daily digest, history and dashboard cards on screen (their queries were read in code), an edited submission's revisions.
- Not walked: the campaign's figures as a marketing colleague; whether a recipient's earlier error is still shown after a later success.
