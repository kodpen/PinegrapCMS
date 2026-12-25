---
name: submitted-form-replaced-change
description: Two people change the same field of one record: the last save wins and its author is told the field, the colleague and where the replaced text is; every door's own way (#19357)
module: submitted_form_meanwhile
---

## What does the one who saves last read?
- Architect (2026-12-24, #19357): nobody is stopped; the notice names the field and the colleague and links to the History, where both texts stand. Before, both read "The form has been saved." and the first one's line was gone.
- Said only when the field was changed by both, and not the same way. Different fields are both kept ([[submitted-form-opened-earlier]]).

## How does each door say it?
- Edit Submitted Form, and a form item view page's edit form for staff: a warning with "Compare the two in the History" (that revision against the values now). A form without History prints the replaced text itself (2,000 characters).
- A visitor or a form editor on the site: only that someone else changed the field; no name, no text, no panel address.
- An upload field names the file that went; a rows field and the Form Editor are told too.
- Submitted Forms list, quick edit of Form Editor: a toast. Status has two values, so nothing can be lost.
- Preview: it asked "Keep mine / Keep theirs" already; it names the colleague now (`by` of a conflict).
- API `forms.submission_update`: `values_was` (the values as read) brings `replaced` in the answer: field, values, file_id, user_id, user, revision_no. Without `values_was` it is empty; nothing is refused.
- A change proposed in the Workspace is refused when the record changed meanwhile, as before.

## How is it known?
- `<field id>_opened`, posted beside `_was`: a mark of the stored answer the form opened with. `_was` cannot tell it for rich text: the editor writes its own spelling into it, and every edited article would have read as changed by a colleague. A form without the mark says nothing.
- Who: the revisions are read after the save (the first change of an item records the state before it then); the person is who saved the first of the revisions in a row that hold the text, not who saved last. Not known: "someone else". The same person in two windows is told so.

## What was fixed with it?
- Compare cut a long text at its first 300 characters, so a line added at the end of an article read the same on both sides. Long texts show the part that differs (`pg_record_revision_excerpts()`).
- The classic form item view page printed no warnings, so an upload the server could not keep was not told there either.

Tests: `tests/submitted_form_meanwhile_test.php`, `tests/record_revision_history_test.php`.

Related: docs/memory/ui/submitted-form-page-edit-was.md, docs/memory/designer/collection-history.md, docs/memory/api/api-form-submission-writes.md
