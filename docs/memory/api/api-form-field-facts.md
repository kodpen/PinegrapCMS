---
name: api-form-field-facts
description: FormField facts of GET /forms/{id}/fields beside the type: format, multiple, kind_target, upload, help, role, writable, a Status option's publishes; where each is read, what is not stored
---

## What does a field say about its answer?
- `format` (`api_form_field_format()`, pure): `YYYY-MM-DD` for a date, `HH:MM` for a time, `YYYY-MM-DD HH:MM` for a date and time, `email` for an e-mail address (the types `api_form_answer_format_refusal()` refuses), `decimal` for a collection's number kind (`pg_coll_number_value()`: a point, no thousands separator), `HH:MM:SS` or `HH:MM:SS.mmm` for a duration (`duration_unit`; a value's `seconds`); null elsewhere. A test keeps every refused type with a format.
- `multiple` is `api_form_field_takes_many()`: true for a check box group and a multiple pick list (before FP3 it was the raw column, false on a check box group).
- `kind_target` (`FormFieldKindTarget`, null elsewhere): `{form_id, name, answer}`; a reference names the form it points at (`form_fields.reference_page_id`, its page name) and `answer` `reference_code`; a product `product_id`, a page `page_id` with form_id and name null. A rows field keeps `child_form_id`, its kind_target is null.
- `upload` (`FormFieldUpload`, null elsewhere): `{types, max_bytes, image_only}` from `api_files_form_field_types()` and `api_files_size_limit()`, what `POST /files` with `form_id` and `field` holds (`api-form-upload-answers.md`).
- `help`: `form_fields.information`, tags stripped, null when empty. Only an information field writes it; a designed field's help text is not stored in the table.
- `writable` `{create, update}`: false for an information field (`pg_submitted_form_fields()` leaves it out) and a signature; an office use only field is true, the forms scope's holders see it on the screen.
- `not_before` (`FormFieldNotBefore`, null elsewhere): `{field, same_day}`, a date field's rule "Not before this field" while it holds (`custom-form-not-before-field.md`); the API's own writes are not held to it.
- `asked`: false for a question taken off a designed page while its answers were kept (`designed-form-question-retired.md`); true elsewhere.
- `default_value` stays the default; no second `default` key was added.

## Where does role come from?
- Only for a collection (`custom_form_pages.collection`, `api_form_collection_settings()`); a classic form gives null on every field.
- `api_form_field_roles()` (pure), one role per field, one field per role: `custom_form_pages.share_image_field_id` (a file upload field) is `cover`; then `form_fields.rss_field`: `title`, `description` is `summary`, `category`, `media` is `cover` when no share picture is named; kind `slug` is `slug`; `status` is the first choice field the record page's view keeps to one value.
- The record page is `pg_ap_record_page()` (designed views only), its filters `pg_sw_record_view_filters()`; `api_form_live_value()` takes an `is equal to` filter with a fixed value and no dynamic value.
- Not stored, so null: `body` (no column says which text area is the post's body) and `publish_date` (a date filter against today is a filter, not a role; FP4's `live_when` reads it).

## What does publishes say?
- On the options of the field whose role is `status` only: true on the value the view keeps to, false on the others; null on every other field's options.

Tests: `tests/api_forms_test.php`. MCP: the `pinegrap://forms/{id}/fields` description names the keys (`mcp-form-guidance.md`).

Related: docs/memory/api/api-form-facts.md, docs/memory/designer/record-view-filters.md
