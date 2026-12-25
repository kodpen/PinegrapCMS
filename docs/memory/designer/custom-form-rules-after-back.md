---
name: custom-form-rules-after-back
description: A designed form after the browser's Back: "Show this field if", "Require this field if", group and step rules are worked out again on pageshow; what the browser gives back and what not (#19106)
module: custom_form
---

## Why are the rules worked out on `pageshow` too?
- After Back or a reload the browser fills the answers in later than `DOMContentLoaded` and fires no change or input event. The rules had been worked out on the empty form: the answer read "Yes" while the field it shows stayed hidden and disabled, and the form was refused for a required field that was not on the screen.
- `pg_cf_validation_script()` keeps every rule's own function in `rules`, the shown rules (fields, groups, steps) before the required ones, and runs them once more on `pageshow`.
- A step that came or went sends one `change` on the form, which the steps script follows ("Step n of m", Next). An ordinary load sends none, so it writes no draft and shows no "Start over".

## What does the browser not give back?
- The text typed in a box that is disabled when the page is read (Chromium): the field is shown again but empty. A stepped form with a draft puts its answers back itself (`custom-form-steps.md`).
- A field shown by the answer of such a box stays hidden until it is typed again.

## How was it seen?
- On a sandbox in Chromium: a field rule, a required rule, a group and a step, at 390 and 1440 px. Firefox and Safari were not at hand. `tests/custom_form_shown_when_test.php` reads the script.

Related: docs/memory/designer/custom-form-shown-when.md, docs/memory/designer/custom-form-group-rule.md
