---
name: custom-form-surveys
description: What binds the designed forms' survey parts (conditions, Try the form, Star rating, Scale, Table question, Ranking, Picture choice, "Other", the Summary tab) and what was left out
---

## What is it?
- Owner (2026-12-04, `workflow/decisions-made-product-161.md`): "şu seçilince şu gelir" in forms, behaving the same in the page designer, new fields as in Microsoft Forms, forms made stronger. Built in 2026.11 (#13947 the last).
- The drawings, kept: `form-conditions-drawing.md` (C1 to C3), `form-new-fields-drawing.md` (N1 to N6), `ui/form-summary-drawing.md` (S1).

## Which file holds each part?
- Conditions ("Shown when", "Required when", up to three with all or any): `custom-form-rule-conditions.md`, `custom-form-shown-when.md`, `custom-form-field-rules.md`; on a field group or a step: `custom-form-group-rule.md`.
- "Try the form" switch on the canvas: `form-try-canvas.md`.
- Field kinds: `custom-form-kind.md` (the key and "Star rating"), `custom-form-scale.md`, `custom-form-table.md`, `custom-form-ranking.md`, `custom-form-picture.md`; the "Other" option: `custom-form-other.md`.
- The answers summary: the read `custom-form-summary-read.md`, the tab `ui/form-summary-tab.md`.

## What binds every part?
- Designed forms only; the legacy form renderers and field screens stay (`custom-form-logic.md`).
- A form that uses none of it renders byte for byte as before; a rule stored in the old one-condition shape is read, never rewritten by an update.
- What the browser hides or asks, the server decides again: a hidden field's value is dropped, an answer is checked against its kind (#5035). Staff paths, the API and MCP stay exempt.
- No table, column or `form_fields.type` value: rules and a field's kind are keys of `form_fields.rules`, cleaned by `pg_cf_rules_clean()`. A new control goes through both twins (`_pg_cf_controls()`, `_cfFieldsOf()`) and `system-widget-change-checklist.md`.
- One verdict, two twins: the PHP rule functions and their JavaScript twin read the same vectors file under `tests/fixtures/`.
- A new field answers and sends without script, by keyboard and on a phone (44 px targets), and shows in Submitted Forms, the export, the mails and the API as plain text.
- A new kind adds its summary shape to `pg_form_summary_shape()` and a card body to `pg_form_summary_card_body()`, with a test in `tests/form_summary_test.php`.

## What was left out?
- Jumping to a chosen step by an answer (a step's own rule covers it), a calculated field, a score total.
- A chart export, a shared public result page, the API read of a summary.
- The e-mailed satisfaction surveys (`platform/feedback-loop.md`): unchanged, not joined with form fields.

Related: docs/memory/designer/custom-form-overview.md, docs/memory/designer/custom-form-summary-read.md, docs/memory/ui/form-summary-tab.md
