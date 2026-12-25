---
name: submitted-forms-option-filter
description: The box of a question in Submitted Forms' advanced filters: when a text names one of the options and finds that option alone, when it is searched inside the answers, the case rules
module: submitted_form_list
---

## What does a text in a question's box find?
- A text that is one of the question's options, by its value or its text and without case, finds the answers that are that option (`pg_submitted_form_list_named_option()`, pure). "Satisfied" listed the "Dissatisfied" answers too, and 1 on a 0 to 10 scale every 10 (#19234, PR #19706).
- Any other text is searched inside the answers (`LIKE '%text%'`): a part of an option, a text box, an "Other" text.
- Only a pick list, a radio group and check boxes have options. On a form with several pages each page's own options are asked.

- A whole date or time typed the way the list shows it finds the answers of a date, date and time or time field, which are stored as 2026-12-26 and 14:30 (`pg_submitted_form_list_stored_moment()`, PR #20383). Before, 26/12/2026 found nothing. A part of a date is searched as typed; the toolbar's search box reads no date.

## Which option is named when two are alike?
- The same spelling wins over one that differs in case, and that over one with ss for ß. Two options of one text are both found, and so is a text that is one option's value and another's text.
- Case is read by the default and by the Turkish rules ("ığdır" is "Iğdır", "istanbul" is "İstanbul"); a Greek final sigma is a sigma. An accent is another word: "schon" does not name "schön".
- A number is read as text: "01" does not name 1. An option without a value is no answer and is not named.

## How is it asked in SQL?
- `form_data.data IN (…)`, and the answers that are exactly another option of the field are left out (`CAST(data AS BINARY) NOT IN (…)`): the collation `utf8mb4_unicode_ci` holds "schon" and "schön" for one text, "Masse" and "Maße" too, but not ı and i.
- Check boxes keep one row for each ticked box, whoever writes them (site, panel, import, API), so nothing is split.
- An option renamed since is named by each text it had and finds the answers under all of them (`designer/form-option-renamed.md`).
- "Other" is named by its text and by those it had (`designer/custom-form-other-reworded.md`); it finds the answers with a typed text and without.

## Who uses it?
- `pg_submitted_form_list_filter()`: the list, the Summary, Export, Export to Excel, "Export this view to Excel" and the kept filters of a list tab, so all count the same. The API has filters of its own and does not go through it.

## How are the answers typed in the Excel files?
- A rating's, a scale's or a Number field's answer is a number and a date field a date in Export to Excel and in "Export this view to Excel" (`pg_submitted_form_export_type()`). A text box is text (a phone number keeps its first 0), and so is a column that is another kind of field on another page of the form. The CSV holds the stored values. A Number field was text before PR #20383, so SUM over it gave 0; a number of more than 15 digits stays text, Excel would round it.

Tests: `tests/submitted_form_list_test.php`.

Related: docs/memory/ui/submitted-forms-answer-columns.md, docs/memory/ui/submitted-form-overview.md
