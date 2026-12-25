---
name: office-collects-client-documents-hunt
description: Bug hunt (#20181) of an accounting office that collects its client firms' papers every month, in Turkish and German; what the walk covers, what was fixed, read clean and left
module: submitted_form_writes, submitted_form_list_edit, custom_form_outputs
---

## What does the walk cover?
- On a sandbox: sixty private client folders and contact groups, one folder all clients read, two people of one firm, one person of two firms, a colleague with twenty clients.
- A classic form with four uploads whose choice of firm names the upload folder, saved half way on a phone (390 px) and finished on its record page; the office's list and record in the German panel; an account that loses its access.

## What was fixed (#20181)?
- "Save for Later" could not be pressed while a required field was empty: the browser held the form back. `pg_cf_save_button_unchecked()` adds `formnovalidate` to the drawn markup, stored layouts included.
- Files added or replaced later went to the field's folder, not the chosen firm's: `platform/form-upload-folder-fallback.md`.
- A scan over the server's request limit on the record page answered "Record not found.": `platform/form-upload-beside-fields.md`.
- One refused file emptied the other file boxes without a word there; they are named now (`pg_cf_files_again_message()`).
- The classic (system) form and the record page's edit form drew no warnings at all: both print `get_messages()`.
- A draft finished later sent its e-mails but no `form.submitted` event: no flow or webhook started, and no bell row told staff. `pg_submitted_form_completed_actions()` announces it whenever it sends the form's e-mails (Edit Submitted Form, the list's Status, Publish).
- The record page's buttons read "Complete" and "Incomplete", a status in every translation ("Abgeschlossen"); they read "Submit" and "Convert Incomplete".

## What read clean?
- Access ended, taken away or a disabled account: page, file and small picture are refused from the next request on, in an open tab too.
- A colleague of the firm does not see another sender's draft on a list with the viewer filter; another firm's person is refused file and record.
- A paper of the wrong firm's choice opens for nobody of that firm.
- File Manager, Edit User, contact groups and forms with sixty clients at 1,440 and 390 px in German: no overflow, no PHP notice.

## What was left?
- A campaign scheduled for a group filled by rules ("has not sent the form") keeps the people picked when it was made: who sends in between is still reminded. A group is up to an hour old at that moment.
- No group rule asks "has not sent the form this month"; a form a month is needed.
- A draft's submitted date stays the day it was saved, so the list's month is that of the first day.
- Finishing a draft writes no contact fields and joins no contact group, as sending at once does.
- After "Save for Later" the page does not say where the draft is; a list page with the viewer filter shows it.
- A form upload moved into a client's folder is not listed on a folder view page and opens for its sender alone; a ZIP holding one too (`decisions-made-files.md`).
- Completing a record over the API announces nothing.
- "Please choose these files again" and "Connected records" have no German yet.
- Read in memory only: signature, invoice and payment, boards, repeating tasks, erasure.

Tests: `tests/office_collects_client_documents_test.php`.

Related: docs/memory/platform/document-archive-hunt.md, docs/memory/designer/kindergarten-enrolment-hunt.md, docs/memory/platform/photographer-delivers-hunt.md
