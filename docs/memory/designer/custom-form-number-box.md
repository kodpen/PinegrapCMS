---
name: custom-form-number-box
description: A field drawn as a number box keeps the kind "number" in form_fields.rules; the Summary adds up such a field alone; how an answer is read as a number; the upgrade step
module: form_number_box
---

## What was missing?
- The Summary showed a number box ("How many of you are coming?") as its five latest answers, with no total (#19476, PR #21688). Its row is a plain text box, so nothing told it from a phone or a postcode.

## How is a number box told?
- Kind `{"is": "number"}` in `form_fields.rules` ([[custom-form-kind]]), on a text box. The server sets it from `<input type="number">` when it reads the design (`pg_cf_rules_number_box()` in `_pg_cf_controls()`) and takes it off any other control. The designer's own `_cf.rules` never holds it.
- Every save of a page with a form, a copy, a template, an import and an undo goes through that read; the API and the assistants cannot change a form's widget. A draft written onto its live page is written for a changed kind too, and a field the new layout draws no more keeps its kind (`pg_page_copy_form_fields()`).
- A slider (`range`), a phone and a postcode box have no such kind. The classic field screens draw no number box; an assistant's "New form" can.

## What does the Summary show?
- Shape `total` (`pg_form_number_totals()`): the total, average, smallest, largest, "Left empty", and how many answers are no number. Left empty = the sent submissions of the pages that ask the field, less its answers.
- A collection's Number field (`collection_kind` `number`) has the same shape; a reference or a duration keeps its own.
- No total stands on the public site, and the Excel export does not change.

## How is an answer read?
- One function for every reader: `pg_form_number_answers($rows)` gives stored text => value, null for no number. A choice counted by a number box reads its numbers there ([[custom-form-summary-weighted]]).
- Read: the site's decimal comma, marked thousands, a sign, `1e3`, one unit behind (`3 kişi`, `12 kg`), a currency or percent sign before. Not read, and counted apart, never as 0: words, `3-4`, `10 bin`, `10k`, 1e15 and more.
- Two units are never added up: the one most answers carry counts, the others are apart.
- A lone point is the decimal mark on every site, as in the import: a number box sends `12.5` in every language. Where the comma is the decimal mark the card says how many answers look like `1.000`.

## What does the upgrade do?
- Step 11.0.438 marks the fields of designs saved before, form by form (`pg_form_number_box_page()`), a running experiment's variant included. The place is in config_text `form_number_boxes`, `done` at the end; a second run writes nothing.
- A design that cannot be read is named on the update screen, and its Summary says "If this form has number boxes, their totals come once its design is saved again." (`pg_form_number_box_waits()`, asked of the stored design, no mark kept).

## How long does it take?
- MariaDB 10.11: the step over 404 forms 0.7 s, 85 MB. The Summary of 50,000 submissions and five fields 1.7 s, the same as with the two boxes read as text.

Tests: `tests/form_number_box_test.php`.

Related: docs/memory/designer/custom-form-kind.md, docs/memory/designer/custom-form-summary-read.md, docs/memory/ui/form-summary-tab.md
