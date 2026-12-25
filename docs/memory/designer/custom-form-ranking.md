---
name: custom-form-ranking
description: The "Ranking" form field (kind ranking, board N4): one text area stored as the options in order, the place pick lists, the grip and buttons with script, the site check
module: custom_form_kind
---

## What does a "Ranking" store?
- One field: the options in the visitor's order, first place first, one per line. Drawing: board N4 of `form-new-fields-drawing.md`; built by FF4 (`custom-form-surveys.md`).
- Drawn as one pick list a place, all named alike; the first carries `{"is": "ranking"}` in `_cf.rules`. The design save (`pg_cf_kind_options()` → `pg_cf_ranking_control()` in `_pg_cf_controls()`) writes a `text area` row whose kind holds the options: `{"is": "ranking", "options": [...]}`, no option rows, no default, no address parameter, `rows` the number of options (so Edit Submitted Form shows the whole order).
- Options: plain, one line, at most 200 characters, no two alike, at most 20 (`pg_cf_ranking_options_clean()`, `pg_cf_ranking_max()`; designer `CF_RANKING_MAX`). The kind is valid on a pick list (as drawn) or a text area (as stored), never on a radio group.
- A text area, so Submitted Forms, Edit Submitted Form (a text box of the lines), the export, the mails and the API show the answer as plain text.
- Its label is the fieldset's legend: `_pg_cf_controls()` and `_cfLabelSource()` skip the `<label for>`, which holds the place number.

## How does the site take and check it?
- `custom_form.php` joins the posted list (`<id>[]`, one value a place) into the lines with `pg_cf_ranking_join()` before `pg_liveform_single_values()`, which would empty an array.
- It then refuses an answer that is not every option exactly once (one missing, one twice, one the field does not have) with "Please rank every option of {label} once." (`pg_cf_ranking_ok()`, `pg_cf_ranking_error()`). An empty answer is no answer; the required check decides. Without script a visitor can pick one option twice: this check sends the form back with the places as sent, the error text right after the list (never inside its last row).

## What is its markup?
- Palette item "Ranking" (`CF_PALETTE.ranking`, after "Table question"): `fieldset > legend + ol.list-unstyled.pg-ranking[data-pg-ranking]`, each `li.pg-ranking-row` a `label.pg-ranking-place[for]` with the place number and a `select.form-select` listing every option, the place's option chosen. Starts with Option 1 to 3.
- Form Field panel: "Options", a text box and × an option, "Add choice" up to 20, at least two kept (`_cfRankingEdit()`, `_cfRankingFill()`). Each option is a place: every pick list is rewritten with the list and place i chooses option i. The Options panel and "Fill from the address" are not shown for it.
- `_cfEnsureNames()` gives the pick lists of one list the first one's name, as a group in a fieldset; the canvas audit's repeated-entry rule skips them.

## How is it drawn?
- Without script (`pg_cf_ranking_css()`, the same text in `IFRAME_CSS`; a test compares them): each row the place number and its pick list, 44 px high.
- With script (`pg_cf_ranking_assets()`, once a page when the output has `data-pg-ranking`): the pick lists are hidden but sent; each row shows a grip, the place number, the option's text and "Move up" / "Move down" (44 px). A move or a drag by the grip swaps two pick lists' choices; focus stays on the moved row's button.
- The binder: `pg_cf_ranking_mark()` numbers the list's pick lists; `pg_cf_apply_field_bindings()` names each `<id>[]` and shows that place's line of the answer sent back (`pg_cf_ranking_pick()`), the design's choice otherwise.
- A kept draft and "Start over" set the pick lists and tell the form: the rows' texts follow (#19109). The draft keeps each place apart, as the lists share one name.

Related: docs/memory/designer/custom-form-kind.md, docs/memory/designer/custom-form-table.md, docs/memory/designer/form-new-fields-drawing.md, docs/memory/designer/custom-form-surveys.md
