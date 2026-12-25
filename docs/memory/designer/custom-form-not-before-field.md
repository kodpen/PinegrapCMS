---
name: custom-form-not-before-field
description: Visitor rule "Not before this field" of a designed form's date field (rules.not_before): one date may not come before another of the same form, "The same day is allowed", circles, copies, browser min
module: form_date_order, custom_form
---

## What is stored, and where is it set?
- `form_fields.rules` key `not_before`: `{"field": <other date field's name>, "same_day": true|false}` (PR #20460), true unless it says no; no schema change. On a date or a date-and-time field, naming another one; never a time, month or week box.
- The other field is named, never its row id, as `required_when` names it, so a copy of the form points at the copy's own field.
- Form Field panel: "Not before this field" (a pick list of the form's other date fields) and "The same day is allowed" (`_cfNotBeforeHtml()`). Renaming the other field moves the rule (`_cfRenameField()`).

## When does the rule ask nothing?
- `pg_cf_not_before_of($field, $fields)` (`includes/fn/form_date_order.php`) alone decides; the design save, the site's checks, the drawn control and the API ask it. Twin: `_cfNotBeforeOf()`.
- The named field is gone, is no date field any more, or is office use only. Nothing is asked either while one of the two is empty or hidden by "Show this field if".
- Rules in a circle (A not before B, B not before A, or longer) could lock a form: the rule of the circle's first field in the form asks nothing, the others stand.
- The design save takes such a rule off the row (`pg_cf_not_before_settle()`); the design keeps it, and the panel says in amber why it is off, so a field put back brings it back.

## What is compared, and what does the visitor read?
- Two dates with a time: the whole value, so "the same day" is the same moment; switched off, a later one. Else the days alone. Read in the site's own date order (`pg_cf_not_before_day()`).
- The field's own validation message, else "{var:1} cannot be before {var:2}." (same day allowed) or "{var:1} must be after {var:2}.".
- "Not before today" is asked first. Saved for later is checked too, as that rule is.

## Who is held to it?
- Site submissions (`pg_cf_check_rules()`) and a visitor's own edit of a record: `pg_submitted_form_check_date_order()`, once for the whole form, since moving the arrival alone breaks the departure's rule and the field loop skips an untouched answer. The refusal stands on the other date when only that one is drawn; two dates left as stored are not asked again.
- Exempt: the panel, the API, MCP.

## And in the browser?
- `data-pg-not-before` (the other field's id), `-same`, `-text`; `pg_cf_validation_script()` moves `min` with the other box (`PgFormRules.firstDay()`), never below the drawn `min`, and back when it is empty or hidden.
- The site's date box follows a moved `min` / `max`: `pg_fields.js` watches both and calls the calendar's `bound()`. Before, its bounds were read once.

## Which copies carry it?
- Duplicate Page, a design's copy, "Make a copy for this page", a draft onto its live page, release bundles, experiments, design templates (saved, exported, imported, installed, Migration), My library, "Convert to design elements" (the rows' visitor rules were dropped before).
- A draft onto its live page used to write the form only when the live field had no rule at all, so a second rule never arrived (`pg_page_copy_form_fields()`).

## Who else knows it?
- `propose_form` and the Studio's `add_form` take `not_before: {field: <label>, same_day}` (`pg_cf_not_before_given()`); the API's `FormField.not_before` reads it. No assistant changes the settings of a field that is there.
- Templates: Hotel (same day off), Campsite, Car Rental, Ferry, Marina (both forms). Travel and the car rental's business form have one date. Installed sites get no data step.

## Tests?
- `tests/form_date_order_test.php`.

Related: docs/memory/designer/custom-form-field-rules.md, docs/memory/designer/custom-form-rule-conditions.md
