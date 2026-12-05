---
name: whatsapp-template-parameter-order
description: In which order the WhatsApp template designer lists a template's examples for review and the test send's parameters: positional by number, named as they appear
module: whatsapp_design
---

## In which order are examples and parameters given?
- `pg_whatsapp_design_parameter_keys()`: `{{1}}`, `{{2}}` … by number, wherever each stands in the text; Meta fills a positional parameter into the variable of its place. Named variables in the order they appear (each parameter carries its name).
- Used by `pg_whatsapp_design_components()` (the body's `example.body_text`) and `pg_whatsapp_design_send_components()` (header and body parameters).
- The samples column and the sample rows keep the order of appearance (`pg_whatsapp_design_variables()`); the chips' editor numbers by appearance, so a draft made with chips is in order anyway.

## What did it fix?
- Bug hunt (2026-12-05): a template made in WhatsApp Manager as "Order {{2}} … {{1}}" got its two test values swapped, and a draft typed so sent its examples swapped to the review.

Related: docs/memory/platform/whatsapp-template-designer.md
