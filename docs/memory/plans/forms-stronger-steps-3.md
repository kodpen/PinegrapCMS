---
name: forms-stronger-steps-3
description: Steps FA1 and FA2 of plan forms-stronger, the answers summary: the read that sums a form's answers by each field's kind, the "Summary" tab of Submitted Forms
---

## Where is the plan?
- `forms-stronger.md`. Its holder, the architect, marks lines `free`. The drawing: `ui/form-summary-drawing.md`, board S1.

## Which steps?
- FA1 (M, `free`) The read. After FF1. No screen.
  - A new module `includes/fn/form_summary.php`: for one form, the list's period and filters, one entry per field in the form's order, shaped by `pg_cf_field_kind()`: a number kind gives count, average and a count per value; a choice gives a count per option; a text gives its count and five latest answers; the rest a count.
  - Counted in SQL over `form_data`, one query a field at most, never by loading the submissions; complete submissions only; the viewer's folder rule as the list's (`pg_submitted_form_list_*`).
  - A field kind not built yet (table, ranking, "Other") falls back to its control's summary; each field step that lands after this one adds its own shape and test.
  - The PR states the time over a form with 100,000 submissions. Test: each shape, the period, the folder rule, an empty form.

- FA2 (M, `free`) The "Summary" tab: board S1, lines 1 to 11. After FA1 and after the last field step has landed.
  - The tab is a state of the list's address (it can be linked and reloaded); the cards are loaded when the tab opens, not with the list.
  - The shapes of lines 6 and 7 (table, ranking) and the "Other" bar of line 5 are finished here if their field steps left them to the fallback.
  - With plan `forms-counted-right` landed, a form name standing on several pages is one summary, its fields matched by name.
  - Screen check: a form with every kind, an empty period, a phone. Closes the plan (`forms-stronger.md`, "How does it close?").

Related: docs/memory/plans/forms-stronger.md, docs/memory/ui/form-summary-drawing.md, docs/memory/plans/forms-stronger-steps-2.md
