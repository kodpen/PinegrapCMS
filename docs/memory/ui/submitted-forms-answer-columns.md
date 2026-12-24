---
name: submitted-forms-answer-columns
description: Submitted Forms narrowed to one form offers its answers in the Columns menu, hidden at first: which fields, headings, how a value is shown, who sees it, the queries it costs
module: submitted_form_list
---

## When does the list offer answers as columns?
- While it is narrowed to one form: one page, the pages of one form name, or the "Page" filter's pick, by the form chooser or one checked form of the advanced filters (`pg_submitted_form_list_one_form()`, pure). For [All] or several forms the list is unchanged. Collections and the blog form have them too, as the Export does.
- They stand before Action, hidden; the list's Columns menu shows, orders and remembers them in the browser (`list-table-lazy-columns.md`). The key is `answer_<field id>`, the id of the first page's field of that name: a list narrowed to another page of the same form name keeps its own choice.

## Which fields, and who sees them?
- `pg_submitted_form_export_fields()` decides: every field but uploads and information blocks. A new rule of the Export holds here at once.
- "Hide from the visitor (staff only)" fields are offered: whoever sees the row (role 0-2, or `manage_forms` with edit rights in the form's folder) sees them on Edit Submitted Form and in the Export. The folder rule is in the list's WHERE, also for the later request of single cells.
- A signature is its stored file name, as in the Export; no picture and no link.

## How is a value shown?
- `pg_submitted_form_answer_cell()`: several values joined with ", "; date and time in the site's format; a rich text answer as its words. A stored text that is no date is shown as it is.
- A Reference, product or page answer is stored as a code or an id and shown by the title of what it names, a deleted one by its code (`pg_submitted_form_reference_text()`, #19067). "Export this view to Excel" writes the title too.
- The cell holds the first 500 characters. "Export this view to Excel" writes the whole answer, a date as a date, a rating's or a scale's number as a number (`pg_submitted_form_export_type()`, PR #19706); Export to Excel does the same. A text box is always text (a phone number keeps its first 0), and so is a column that is another kind of field on another page of the form. The CSV holds the stored values.
- Heading: the field's label cut to 40 characters, its name when it has none; a heading the list has twice gets the field's name in brackets.

## What does it cost?
- One query more for a list narrowed to one form (its fields); none for [All]. With answers shown, one `form_data` query for each batch of rows, whatever the number of columns; with none shown, no `form_data` read.
- One query more for the kinds of the shown fields, and one for each different record they name.
- Answers are not sorted. The search box reads every answer (`visitor-enquiry-hunt.md`), and like the advanced filters' field boxes (`submitted-forms-option-filter.md`) it also finds a Reference answer by the record's title.

Related: docs/memory/ui/submitted-forms-export-columns.md, docs/memory/ui/forms-list-by-name.md, docs/memory/ui/list-table-lazy-columns.md
