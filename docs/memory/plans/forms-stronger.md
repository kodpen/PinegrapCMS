---
name: forms-stronger
description: Plan (owner 2026-12-04): designed forms get wider conditions with "Try the form" on the canvas, six new fields (rating, scale, table, ranking, pictures, "Other"), an answers summary
---

## What is asked?
- Owner (2026-12-04, `workflow/decisions-made-product-161.md`): "şu seçilince şu gelir" in forms, behaving the same in the page designer, new fields as in Microsoft Forms, forms made stronger.
- Today: `designer/custom-form-overview.md`. One "Shown when" and one "Required when" per field with typed answers, a chip on the canvas, steps and a fee; no rating or survey field; no summary.

## What binds every step?
- The drawings decide, every numbered line: `designer/form-conditions-drawing.md` (C1 to C3), `designer/form-new-fields-drawing.md` (N1 to N6), `ui/form-summary-drawing.md` (S1).
- Designed forms only; the legacy form renderers and field screens stay (`designer/custom-form-logic.md`).
- A form that uses nothing of this plan renders byte for byte as before, and a rule stored in today's shape is read, never rewritten by an update.
- What the browser hides or asks, the server decides again: a hidden field's value is dropped, a field's answer is checked against its kind (#5035). Staff paths, the API and MCP stay exempt as today.
- No table, column or `form_fields.type` value. Rules and a field's kind are keys of `form_fields.rules`, cleaned by `pg_cf_rules_clean()`; a new control goes through both twins (`_pg_cf_controls()`, `_cfFieldsOf()`) and `designer/system-widget-change-checklist.md`. A step that needs schema stops and asks.
- One verdict, two twins: the PHP rule functions and their JavaScript twin read the same vectors file under `tests/fixtures/`.
- A new field answers and sends without script, by keyboard and on a phone (44 px targets), and shows in Submitted Forms, the export, the mails and the API as plain text.
- Every new sentence through `_sdT()` or `lang()` with its Turkish (`tools/tr_add.php`). Each step opens its screen at 1440 and 390 px.

## Which steps?
- `forms-stronger-steps.md` (FS1 to FS4, conditions), `-steps-2.md` (FF1 to FF6, fields), `-steps-3.md` (FA1, FA2, summary). One PR each. The holder, the architect, marks lines `free`.
- Order: FS1 and FF1 at once. FS2, FS3, FS4 after FS1, one at a time. FF2 to FF6 after FF1, one at a time. FA1 after FF1; FA2 after FA1 and closes the plan.

## What is left out?
- Jumping to a chosen step by an answer (a step's own rule covers it), a calculated field, a score total: later.
- A chart export or a shared public result page. The API read of a summary.
- The e-mailed satisfaction surveys (`platform/feedback-loop.md`): unchanged, not joined with form fields.

## How does it close?
- FA2's PR writes what lasts into the `custom-form-*` files (rules, each field, the canvas switch) and a `ui/` file for the tab, adds the `[NEW]` line to its body, keeps the three drawing files and deletes the plan files.

Related: docs/memory/plans/forms-stronger-steps.md, docs/memory/plans/forms-stronger-steps-2.md, docs/memory/plans/forms-stronger-steps-3.md, docs/memory/workflow/decisions-made-product-161.md
