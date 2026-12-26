---
name: custom-form-number-box
description: A field drawn as a number box keeps the kind "number" in form_fields.rules, and the Summary of submitted forms shows its total, average, smallest and largest
module: form_summary
---

## How does the Summary know a number box?
- By the kind `number` in `form_fields.rules`, written when the design is saved and read from the stored designs at the upgrade. A phone or postcode box never has it, so it never shows a total.
