---
name: form-steps-hunt
description: Bug hunt of a designed form split into steps (custom_form_steps.php): what was fixed, what read clean, what was left
module: custom_form_steps
---

## What did the hunt read?
- `includes/fn/custom_form_steps.php` (grouping, step buttons, `pg_cf_steps_script()`), its call in `_render_system_widget_custom_form()` and the canvas step samples in `style_designer.src.js`, driven in Chromium on a page drawn by the real functions.

Related: docs/memory/designer/custom-form-steps.md
