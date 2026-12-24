---
name: form-steps-hunt
description: Bug hunt of a designed form split into steps (custom_form_steps.php, #16423): what was fixed, what read clean, what was left
module: custom_form_steps
---

## What did the hunt read?
- `includes/fn/custom_form_steps.php` (grouping, step buttons, `pg_cf_steps_script()`), its call in `_render_system_widget_custom_form()`, the CAPTCHA and refused-field marking, and the canvas step samples (`_sdFormStepPlan()`, `_sdFormStepSamples()`, `_sdFormAddStepNav()`). The script was driven in Chromium on a page drawn by the real PHP functions.

## What was fixed (#16423)?
- Enter in a field on an early step sent the form through the last step's hidden Send: with a later required field empty the form jumped over the steps between to it, with none it was sent unseen. Now Enter runs Next with its checks ([[custom-form-steps]]).
- The "Step 1 of 3" live line was rewritten on every key typed, so a screen reader repeated it after each letter. Now it is written only when it changes.
- A step with no field (text only) took the focus to its Back button; Enter or Space there went back. Now the step's own buttons are skipped: its legend, else the fieldset, takes the focus.

## What read clean?
- Next on step 1 with a required field empty: stays, the text "Fill in this field." under the field, focus on it.
- A refused post: the CAPTCHA answer and the refused fields carry `aria-invalid` (liveform `output_field()`, `pg_form_mark_invalid_controls()`), so the step holding the first one opens and the server's values stay; no draft is restored over them.
- Reload keeps the typed values (Turkish letters too) and the step; Start over empties the form and the draft and goes to step 1; Back focuses the earlier step's first field; the browser's back key leaves the page.
- One break, a break first, a break last, two breaks in a row: grouped as the tests say; one step draws no navigation. Fields hidden by a rule are disabled, so neither Next nor submit stops on them. The markup is unchanged, so 390 px and dark look as before.

## What was left, and why?
- Two forms of the same page id on one page share one draft key: an unusual page, no fault seen in use.
- `pg_cf_steps_script()` and `pg_cf_validation_script()` are emitted once per request; a throwaway render (the editor's region preview) earlier in the same request would take them. Only editor requests do such passes and their canvas is inert.
- The canvas counts the designed step buttons box as a step's content (`_sdFormStepPlan()`), the site takes it out first: a break whose only follower is that box shows one more step on the canvas than on the site.
- A file chosen on an earlier step is lost when the server refuses the post: the browser never refills a file input. The form names it since #20109 ([[kindergarten-enrolment-hunt]]).

Related: docs/memory/designer/custom-form-steps.md, docs/memory/designer/custom-form-open-slots.md
