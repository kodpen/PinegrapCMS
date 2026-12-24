---
name: submitted-forms-bulk-editor-status
description: Submitted Forms' bulk actions Form Editor and Status beside Delete Selected (#19244): what each record goes through, what a record left as it is counts as, and where the form posts
module: submitted_form_list_edit
---

## What do the two actions do?
- With records selected on Submitted Forms, the list's own bulk bar offers "Form Editor" and "Status" beside "Delete Selected". Before (#19244, PR #19509) handing twenty records to one person, or closing them, meant opening each in turn.
- Each asks for its value in a dialog (`pg_submitted_form_bulk_dialog()`): a username (searched as on Edit Submitted Form; typed by a role-3 forms manager; empty takes the editor off) or Complete / Incomplete. It names the number of rows selected.

## What does each record go through?
- `pg_submitted_form_quick_write()`, the write of the list's quick edit, so the single and the bulk change have the same right (the form's folder for role 3), required-field check, revision, log line, e-mails, auto campaigns, programme entry and translation job. A rule for the single change belongs there, never in the bulk code.
- `pg_submitted_form_bulk_run()` never ends on a refusal. The time limit is set again for each record and the run goes on when the browser stops waiting, since completing sends e-mails one by one.

## What does the result say?
- "357 form(s) were changed, 3 were not.", then why (`pg_submitted_form_bulk_texts()`): refusals grouped by reason with ten reference codes at most; records the user may not change only counted, never named; records that had the value already; rows the list no longer holds. Nothing changed is an error, not a notice.
- A record out of the user's folders is dropped when the selection is read back (`pg_submitted_form_list_selected_ids()`), so it is told as no longer in the list; "You may not change" is for a right lost between that read and the write.
- An unknown username is refused once, before any record is read.

## Where does it post?
- To `view_submitted_forms.php` (`bulk_field`, `bulk_status` or `bulk_form_editor`, `selection`, `list_params`), answered before the screen keeps its request values as filters, then a redirect. The filters are those the page was drawn with; unknown ones change nothing.
- Each dialog is a form of its own, not fields of the list's form: Return in its field sends that change and no other.
- The dialogs are built after the advanced filters: `pg_fields_script()` prints once, and the date filters need it beside their date order (`tests/list_date_filters_test.php`).

## What else changed on the screen?
- The list clears its warnings once drawn (`clear_warnings()`); "… no longer in this list" after Delete Selected came back on every visit.

Measured on a sandbox without a mail server: 387 records, 1.1 s for Form Editor, 1.3 s for Status. Tests: `tests/submitted_forms_bulk_test.php`.

Related: docs/memory/ui/list-table-quick-edit-submitted-forms.md, docs/memory/ui/list-table-driver-lists.md, docs/memory/ui/many-rows-one-action-hunt.md
