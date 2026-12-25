---
name: support-forms-hunt
description: Bug hunt of a custom form that opens a support request (2026-12-18): files, an empty address field, office use only fields fixed; what read clean and what was left
module: support_forms
---

## What was fixed?
- A file the visitor uploaded never reached the support box: the request's text skipped file upload fields and the mail had no attachment. Now the text names the file and it goes as an attachment (multipart mail), kept by the intake under the card as a channel file: in the form's order while together at most `PG_SUPPORT_FORM_FILES_MAX` (15 MB; the intake reads no mail over 25 MB, `pg_support_form_files_taken()`). A file past it, or one the channel refuses, is named in the text only.
- A signed-in visitor who left an optional address field empty got the form's confirmation at their account address but no request was opened. Now the account's address is used (`pg_support_form_address()`).
- Office use only fields (their default or the folder name) were listed in the request, which the customer reads on My Account. Now left out, as in the sender's own copy of the form's mail.

## What read clean?
- Subject: empty field gives the form's name and reference code; 255 characters; `[#T<n>]` tags cut; Turkish letters as a UTF-8 encoded word, parsed back whole. Header line breaks cannot add a header.
- Body: plain text, so HTML typed in a field is shown as typed; several lines under the label; check box answers joined.
- A form submitted twice is two records and two requests; the same record run twice (payment callback) is a duplicate by its Message-ID. A fee owed opens nothing until paid.
- A box deleted, switched off or no longer a support box: nothing opened, quietly. Editing the page then refuses the save with "Choose the support box the requests go to." until a box is chosen or the switch is off.
- CAPTCHA and spam refusals stop the record before it is stored, so no request.
- The tie to user and contact only when the address matches.

## What was left, and why?
- The card shows "Sender not verified" on a form's request: the address is typed by the visitor, so the warning is true.
- The box's automatic answer goes at most once a day per address (`WS_MAIL_AUTO_REPLY_EVERY`): a second request that day gets no signed link in an answer. A box rule for every door, not the form's.
- More than `WS_MAIL_SENDER_HOURLY` (20) requests an hour from one address are refused as held and lost for a form (a mailbox reads them later); it stops floods, the log line names it.
- Priority is always Normal: no form setting chooses one (`support-requests.md`, left out).
- Dates and times are listed as stored (2026-12-18, 17:05), not in the site's format.
- A drawn pick list's line shows the option's stored value, as the form's own mails do; a reference shows its label (`support-form-request.md`).
- Not run against a database or mailbox in the cloud session.

Related: docs/memory/workspace/support-form-request.md, docs/memory/workspace/support-requests.md
