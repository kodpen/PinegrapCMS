---
name: custom-form-kind
description: A designed form field's kind (form_fields.rules `kind`) and the "Star rating" field: the kind's shape, pg_cf_field_kind(), the markup, the panel rows, the site's draw and where "4 / 5" is shown
module: custom_form_kind
---

## What is a field's kind?
- A key of `form_fields.rules`: `{"kind": {"is": "rating", …its settings}}`. No column and no new `form_fields.type` value. Not `_cf.kind`, which is a collection field's kind (`collection-fields.md`).
- A field without a kind is what its control says: `pg_cf_field_kind($field)` returns `array('is' => <form_fields.type>)`. Its designer twin is `_cfKindOf(lead)`; `_cfFieldsOf()` gives every field a `kind`.
- `pg_cf_kind_clean($kind, $type)` (`includes/fn/custom_form_kind.php`) gives the one shape, or null for an unknown kind or one that does not fit the type; `pg_cf_rules_clean()` keeps `kind` through it.
- Kinds so far: `rating` (below), `scale` (`custom-form-scale.md`), `table` (`custom-form-table.md`), `ranking` (`custom-form-ranking.md`, on a pick list or a text area) and `picture` (`custom-form-picture.md`, on a radio group or check boxes).
- `number`, a text box drawn as a number box, set by the server: `custom-form-number-box.md`.
- `video` (a YouTube or Vimeo address on a text box) and `updated` (an update time on a date and time, `after` = the publication field) change what a record's page prints: `record-update-time-and-video.md`.
- The "Other" option is no kind but a rule of its own, `rules.other` (`custom-form-other.md`).

## What does a "Star rating" store?
- Kind `{"is": "rating", "count": 3..10 (default 5), "shape": "star" | "heart" | "number"}`, on a radio group only (type stays `radio button`). Drawing: board N1 of `form-new-fields-drawing.md`.
- Its options are the numbers 1 to N: `_pg_cf_controls()` replaces the drawn ones through `pg_cf_kind_options()`, so the site's option check of `custom_form.php` refuses any other answer.

## What is its markup?
- Palette item "Star rating" (`CF_PALETTE.rating`, after "Radio group"): `fieldset > legend + div.pg-rating[data-pg-rating=star]` holding flat pairs `input.btn-check[type=radio][value=N]` + `label.btn.btn-outline-secondary.rounded-circle` with the number as text. The kind sits in `_cf.rules.kind` of the first radio.
- Form Field panel: "How many" rewrites the row's pairs (`_cfRatingFill()`, the radios already there kept in order); "Shape" writes the kind and the row's `data-pg-rating`. The Options panel is not shown for a rating.

## How is it drawn?
- `pg_cf_rating_css()`: 44 px targets; star or heart glyphs 28 px in the warning colour, filled for the chosen one and those before it (`:has(~ .btn-check:checked)`); Number draws grey outlined round buttons (the editor's contrast check refused warning-coloured digits) filled in the warning colour the same way.
- The selectors are descendant ones and the row has `clear:left`: the canvas wraps every node in `.sd-wrap`, which also kept Bootstrap's floated `<legend>` from being cleared. The canvas has the same text in `IFRAME_CSS` (a test compares them).
- Site: `pg_cf_rating_draw()` (in `pg_cf_apply_field_bindings()`) sets `data-pg-rating` from the stored kind; the custom form widget adds `pg_cf_rating_assets()` once a page when the output has a rating: the stylesheet and a click script that clears the chosen one of a field that is not required.

## Where is "4 / 5" shown?
- `pg_cf_kind_answer_text($field, $value)`: "4 / 5" for a number of the rating; anything else, and every field that is not a rating, unchanged.
- Used in `get_variable_submitted_form_data_for_content()` (`includes/fn/content.php`): the `^^field^^` values of the form mails and of record pages on the site.
- The CSV export and the API keep the stored number: the import reads the export back, and an integration reads a number. Edit Submitted Form shows the radios 1 to N.

Related: docs/memory/designer/custom-form-overview.md, docs/memory/designer/custom-form-scale.md, docs/memory/designer/custom-form-surveys.md, docs/memory/designer/form-new-fields-drawing.md
