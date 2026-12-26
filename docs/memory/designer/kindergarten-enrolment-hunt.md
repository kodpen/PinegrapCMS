---
name: kindergarten-enrolment-hunt
description: Bug hunt of a kindergarten's enrolment season (#20109): a form in steps with uploads, one with a signature, staff's reading, print, export, erasure; fixed, clean, left
module: custom_form_steps, custom_form_outputs, submitted_form_list_edit
---

## Which story was walked?
- Parents apply from a phone (390 px): the child, the parents, health notes shown by an answer, two documents, consent; a classic form with a signature. Staff read, correct, print and export; the form changes in mid-season; a refused family is erased.

## What was fixed (#20109)?
- Staff could not save, complete or add an application whose required fields a rule had hidden ("Which allergy? is required." after "No"): a wrong birth date stayed. `pg_submitted_form_rule_hidden()` (`includes/forms/submitted_form_form.php`) reads the form's rules with the answers being saved; Edit Submitted Form, Add Submitted Form, the list's Complete and the API ask it. A new check of required fields asks it too.
- A form sent back named only the refused file; the others were gone as well, and an optional photo was missing from the next try without a word. `pg_cf_files_again_message()` names them above the form, classic and designed.
- The same after a reload of a stepped form: the browser draft keeps each file's name (never the file), and the line `data-pg-step-files` under the step titles asks for it until the box holds one.
- A contact with only a last name read "[No Name]" on the Submitted Forms list and on Edit Submitted Form: `CONCAT()` with a NULL is NULL. Both screens name it with `pg_person_name()` (#20214).
- Edit Submitted Form on paper read "No file chosen" for a document that is there: buttons are not printed. The file's name is printed, the box to replace it is not.

## What read clean?
- Send pressed twice makes one record; a second child sent straight after with the same address makes its own; a document replaced before sending, and a report chosen and then hidden by "No", are stored right.
- A file over the server's limit and a refused kind bring the step with the field forward; a post over `post_max_size` names the limit, and Back fills the form again (Chromium).
- A refused form leaves no file behind.
- A drawn and a typed signature: the display, the receipt, the CSV.
- A step taken out, an option renamed and a field added: older applications open, keep their answers and save. A field with answers stays, one without goes.
- Erasure takes the submissions, uploads, signatures, contacts and queued e-mails of a person's contact.

## What was left?
- Not in the product: a signature inside a designed form, so none in a form with steps; the limit of a file said before it is chosen; a waiting list outside an application programme.
- The Export and the answer columns hold no uploads (`ui/submitted-forms-export-columns.md`), so a sheet does not tell which document is missing.
- The signature receipt prints a dash for an uploaded document: it shows what the hash covers, and the hash covers no file.
- "Save for Later" is offered to a guest, who is told only that it was saved, not how to come back to it.
- Not walked: the language of the mail to the parent, a real mail server, SMS.

Tests: `tests/kindergarten_enrolment_hunt_test.php`.

Related: docs/memory/designer/custom-form-steps.md, docs/memory/designer/form-steps-hunt.md, docs/memory/ui/form-changed-after-answers.md, docs/memory/designer/custom-form-shown-when.md
