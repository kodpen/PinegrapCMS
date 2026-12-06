---
name: custom-form-scale
description: The "Scale question" form field (kind scale, board N2): what it stores, its markup and panel rows, how it wraps on a phone, where "7 / 10" is shown, and why its labels differ from the drawing's words
module: custom_form_kind
---

## What does a "Scale question" store?
- Kind `{"is": "scale", "from": 0|1 (default 0), "to": 5..10 (default 10), "left": text, "right": text}` in `form_fields.rules`, on a radio group only (type stays `radio button`). Drawing: board N2 of `form-new-fields-drawing.md`; built by FF2 (`custom-form-surveys.md`).
- The end texts are plain, one line, at most 80 characters (`pg_cf_scale_end_clean()`, twin `_cfScaleEndClean()`).
- Its options are the numbers From to To (`pg_cf_kind_numbers()`, which also gives a rating's 1 to N): `_pg_cf_controls()` replaces the drawn ones through `pg_cf_kind_options()`, so the site's option check refuses any other answer. Stored: the number.

## What is its markup?
- Palette item "Scale question" (`CF_PALETTE.scale`, after "Star rating"): `fieldset > legend + div.pg-scale[data-pg-scale]` holding flat pairs `input.btn-check[type=radio][value=N]` + `label.btn.btn-outline-primary`, then `div.pg-scale-ends` (Bootstrap `d-flex justify-content-between small text-body-secondary`) with the two end texts as spans. The kind sits in `_cf.rules.kind` of the first radio.
- Form Field panel: "Lowest number" (0, 1) and "Highest number" (5 to 10) rewrite the row's pairs through `_cfRatingFill()` (the radios already there kept in order); "Left text" and "Right text" write the kind and the span under that end. The Options panel is not shown for a scale.

## How is it drawn?
- `pg_cf_scale_css()`: a grid of equal columns in one row, buttons 44 px high; under 480 px rows of six (eleven buttons wrap into two rows), the end texts stay at the ends. The chosen one is filled by Bootstrap's `.btn-check:checked + .btn-outline-primary`.
- The canvas has the same text in `IFRAME_CSS` (a test compares them); there a label's `.sd-wrap` is the grid cell and a radio's wrapper is taken out of the grid.
- Site: the custom form widget adds `pg_cf_scale_assets()` (the stylesheet only, no script) once a page when the output has `data-pg-scale`. The end texts are drawn from the markup, not from the kind.

## Where is "7 / 10" shown?
- `pg_cf_kind_answer_text()`: a scale's number reads "N / To" in the `^^field^^` values of the form mails and record pages, as a rating's "4 / 5". A value outside From to To stays as stored.
- The CSV export and the API keep the stored number, as for a rating.

## Why are the labels not the drawing's words?
- The designer's words are global `_sdT()` keys with one Turkish each: "Scale" is the transform's "Büyüme", "From"/"To" the mail's "Kimden"/"Kime", "Not at all" the review's "Tekrarlanmaz". So the field is "Scale question" (as N3's "Table question"), the rows "Lowest number" / "Highest number", the default ends "Not at all likely" / "Extremely likely".

Related: docs/memory/designer/custom-form-kind.md, docs/memory/designer/form-new-fields-drawing.md, docs/memory/designer/custom-form-surveys.md
