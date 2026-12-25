---
name: form-field-binding-text
description: form_fields.contact_field is plain text (poll 468): the SMS Opt-In binding was stored empty; the one list every posted binding passes, the step that writes lost bindings
module: custom_form
---

## Why is form_fields.contact_field plain text?
- As an ENUM that ended at `image` it had no room for `opt_in_sms` (new in 2026.11.0): MySQL stored '' without an error, `custom_form.php` read no binding and a visitor's tick left no SMS consent row.

Related: docs/memory/core/sms-consent-custom-form.md, docs/memory/workflow/decisions-made-schema-95.md
