---
name: custom-form-kind
description: A designed form field's kind (form_fields.rules `kind`) and the "Star rating" field: the kind's shape, pg_cf_field_kind(), the rating's options and its answer shown as "4 / 5"
module: custom_form_kind
---

## What is a field's kind?
- A key of `form_fields.rules`: `{"kind": {"is": "rating", …its settings}}`. No column and no new `form_fields.type` value.
- A field without a kind is what its control says: `pg_cf_field_kind($field)` returns `array('is' => <form_fields.type>)`.
- `pg_cf_kind_clean($kind, $type)` (`includes/fn/custom_form_kind.php`) gives the one shape, or null for an unknown kind or one that does not fit the type. Plan step FF1 of `plans/forms-stronger.md`.

## What does a "Star rating" store?
- Kind `{"is": "rating", "count": 3..10 (default 5), "shape": "star" | "heart" | "number"}`, on a radio group only (type stays `radio button`). Drawing: board N1 of `form-new-fields-drawing.md`.
- Its options are the numbers 1 to N (`pg_cf_rating_options()`), so today's option check of `custom_form.php` refuses any other answer.

## How is a rating's answer shown?
- `pg_cf_kind_answer_text($field, $value)`: "4 / 5" for a number of the rating; anything else, and every field that is not a rating, unchanged. Submitted Forms, the export, the mails and the API read it.

## What is still to be wired?
- The calls in `includes/fn/custom_form.php` (`pg_cf_rules_clean()`, `_pg_cf_controls()`, `pg_cf_apply_field_bindings()`), the `require_once` in `functions.php`, the palette item and `_cfFieldsOf()` in `style_designer.src.js`: held by open PRs when the module landed; the FF1 PR's "Decision question" names them.

Related: docs/memory/designer/custom-form-overview.md, docs/memory/plans/forms-stronger.md, docs/memory/designer/form-new-fields-drawing.md
