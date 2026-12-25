---
name: custom-form-not-before-field
description: Visitor rule "Not before this field" of a designed form's date field (rules.not_before): one date may not come before another of the same form, "The same day is allowed", message, browser min
module: custom_form
---

## What is stored?
- `form_fields.rules` key `not_before`: `{"field": <other date field's name>, "same_day": true|false}`; no schema change. The other field is named, never its row id, as `required_when` names it, so a copy of the form points at the copy's own field.

Related: docs/memory/designer/custom-form-field-rules.md, docs/memory/designer/custom-form-rule-conditions.md
