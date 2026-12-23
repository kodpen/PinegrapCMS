---
name: custom-form-quiz-panel-import
description: Quiz Score of a record added with Add Submitted Form or brought in by Import Submitted Forms: when it is scored, the file's quiz_score column, an incomplete row, a second import, what it costs a row
module: submitted_form_writes, submitted_form_import
---

## When does a record added in the panel get its Quiz Score?
- "Save and Complete" on Add Submitted Form scores it from its answers, whether or not "Send notification e-mails" is on: `pg_submitted_form_create()` calls `pg_cf_quiz_rescore()` for a completed record once every answer is stored. The designer's new record, the Workspace assistant's and the Site API's go through the same function.
- "Save for Later" stores 0; the record is scored when it is completed on Edit Submitted Form.
- Before #18347 only the e-mails' path scored it, so the score was 0 without them.

## And an imported one?
- `import_submitted_forms.php` scores each row imported as complete (before #18347: 0). A row with the status Incomplete, or a word that is no status, stays 0 until it is completed in the panel.
- A question whose column is not in the file, or whose cell was refused, counts as a wrong answer.
- A second import of the same file updates nothing: it makes new records, each scored by itself.

## What happens to the file's quiz_score column?
- It is not read: the score comes from the row's answers and the form's Correct Answers of today, so one changed since the export gives a new score, as every other way of making a record does. In an exported file it is one of the record's own columns, which fill no field, and the File Format text says the score is not taken from it; in a hand-made file its heading is named among the columns left out.

## What does it cost?
- Five queries a complete row of a quiz, about 1 ms: 3,000 rows of an eight-question form took about 12 s instead of 9 s in a sandbox (17 queries a row instead of 12). Whether the form is a quiz is asked once a file, so any other form costs nothing more a row.

Related: docs/memory/designer/custom-form-quiz.md, docs/memory/ui/submitted-form-import-export.md
