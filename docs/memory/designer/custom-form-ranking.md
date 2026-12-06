---
name: custom-form-ranking
description: The "Ranking" form field (kind ranking, board N4): one field stored as the options in order one per line, its markup, the place pick lists without script, the grip and buttons with it, the site check
module: custom_form_kind
---

## What does a "Ranking" store?
- One field: the answer is the options in the visitor's order, first place first, one per line. Drawing: board N4 of `form-new-fields-drawing.md`; plan step FF4 of `plans/forms-stronger.md`.
- Drawn as one pick list a place, all named alike; the first carries the kind `{"is": "ranking"}` in `_cf.rules`. The design save (`pg_cf_kind_options()` in `_pg_cf_controls()`) stores the field as a `text area` whose kind holds the options: `{"is": "ranking", "options": [...]}` (2 to 20, plain, one line, at most 200 characters each, no two alike).
- A text area, so Submitted Forms, Edit Submitted Form, the export, the mails and the API show and edit the answer as plain text.

## How does the site take and check it?
- `custom_form.php` joins the posted list (`<id>[]`, one value a place) into the lines (`pg_cf_ranking_join()`) before the single-value step, then refuses an answer that is not every option exactly once: one missing, one twice, or one the field does not have (`pg_cf_ranking_error()`). An empty answer is no answer (the required check decides).

## What is its markup?
- Palette item "Ranking" (`CF_PALETTE.ranking`, after "Table question"): `fieldset > legend + ol.list-unstyled.pg-ranking[data-pg-ranking]`, each `li.pg-ranking-row` a `label.pg-ranking-place[for]` with the place number and a `select.form-select` listing every option, the place's option chosen.
- Form Field panel: "Options", a list of text boxes with a remove button and "Add option"; each option is a place and a row, every pick list keeps the same list.

## How is it drawn?
- Without script each row is the place number and its pick list (`pg_cf_ranking_css()`, 44 px). With script (`pg_cf_ranking_assets()`) the pick lists are hidden and each row shows a grip, the place number, the option's text and the "Move up" / "Move down" buttons; moving rewrites the pick lists, so the post is the same.
- The binder (`pg_cf_apply_field_bindings()`) names each pick list `<id>[]` and chooses each place's line of the stored or posted answer (`pg_cf_ranking_mark()`, `pg_cf_ranking_pick()`).

Related: docs/memory/designer/custom-form-kind.md, docs/memory/designer/custom-form-table.md, docs/memory/designer/form-new-fields-drawing.md, docs/memory/plans/forms-stronger.md
