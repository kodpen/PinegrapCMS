---
name: bug-hunt-areas-application-report
description: Bug hunt of an application programme's report and its Excel workbook (includes/fn/application_report.php, 2026-12-09): one fault fixed, what was read clean, what was left
---

## What was the area?
- `includes/fn/application_report.php` and the Report tab of `edit_application_program.php` (`view=report`, `&export=xlsx`): reviewer progress, scores by criterion and reviewer, entries by state, the three-sheet workbook. Tests: `tests/application_report_test.php`.

## What was fixed?
- The workbook's Scores sheet left out each criterion's weight and its count of sent scores, which the tab's "Scores by criterion" shows: an exported report could not be read without the screen. `pg_application_report_sheets()` now writes the rows Weight and Scores before Mean, Lowest, Highest and Deviation (test `test_application_report_workbook_sheets`).

## What was read clean?
- A removed reviewer (`revoked_at` set) is left out of progress and spread, as `core/application-review-report.md` says; a reviewer with nothing sent shows 0 of N and dashes; a round with no entries or reviews gives empty tables with their empty lines.
- An unscored criterion or a fractional score is not counted (`pg_application_export_review()` keeps whole scores only); a weight of zero cannot be saved (`pg_application_criteria_valid()`: whole weights of at least 1 adding up to 100).
- Rounding: means are rounded to four places then two; a double-rounding miss needs more than 100 reviews on one figure exactly at a half, so it was left.
- The workbook: text cells are inline strings, so a value starting with = + - @ is never a formula; numbers stay numbers (no setlocale in the code, so no decimal comma); XML escaping and control characters in `pg_xlsx_xml()`; sheet names cut to 31 characters; a sheet with only its heading row writes.
- Access: the tab and the export sit behind `validate_forms_access()` and the folder rule of the programme's form, before any read. Every label goes through `lang()` and `check_lang.php` resolves them.

## What was left?
- The report leaves a removed reviewer's sent scores out of "Scores by criterion" while the ranking still counts them (remove keeps sent reviews): the report was built that way; changing it is a product question.
- The workbook's heading rows are not marked as headings (not bold, not frozen): a look, not a fault.

Related: docs/memory/core/application-review-report.md, docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-application-review.md
