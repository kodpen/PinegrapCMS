---
name: bug-hunt-areas-form-summary
description: Bug hunt of the Submitted Forms "Summary" tab (2026-12-06, #14056): rich-text answers, exact-text grouping, a cut table label; what read clean, what was left
module: form_summary
---

## Which area and files?
- The answers summary of one custom form (`includes/fn/form_summary.php`, built by FA1/FA2 #13947): the read for the list's period, filters and folder rule, each shape, the merge of a form name's pages, the cards' drawing. The screen's loader in `view_submitted_forms.php` was read, not changed.
- Hunted in #14056, `[iş] Bug hunt: Submitted Forms Summary tab`; tests in `tests/form_summary_test.php`.

## What was fixed?
- A rich-text text area (form_data.type `html`) showed its latest answers with their markup ("<p>Hello</p>"): they are now plain words (`pg_form_summary_answer_text()`), an answer with no words left out.
- The values and ranks queries grouped by the column's collation (`utf8mb4_unicode_ci` folds case, accents, trailing spaces): an option renamed from "yes" to "Yes" shared a group with its old answers under either spelling and its bar could read 0. They now group by `CAST(… AS BINARY)`; an old spelling is its own bar, as any value that is no option.
- A table card fell back to the first row's "Legend · Row" label when the stored label was cut at form_fields.label's 255 characters (a long row statement): the title is found before the start of the row too, and a legend over 120 characters is cut on the card, the whole in its title.

## What read clean?
- The shared FROM/WHERE (period, filters, field filters' EXISTS, folder rule, complete only) and the order of bound values; no column of the joined tables is named `answer`.
- Number shapes (scale from 0, values outside left out), the "Other" bar and its LIKE escape, check boxes counted once per submission, the merge by name, the table fold and its answers query, the ranking average, the empty period, the escaping in every card.

## What was left?
- A ranking numbers an option nobody placed as a place ("4. D –") after the placed ones: as memory describes it, not changed.
- Two table questions with the same table id on two pages of one form name, not merged by name, would share one card: not met on a real form, not changed.

Related: docs/memory/designer/custom-form-summary-read.md, docs/memory/ui/form-summary-tab.md, docs/memory/workflow/bug-hunt.md
