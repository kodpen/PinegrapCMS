---
name: custom-form-render
description: custom_form visitor-facing behaviour: hide-from-visitor (office_use_only) and pg_cf_apply_field_bindings render rules (name/id, select options, required, defaults).
---

## How does "Hide from the visitor (staff only)" work?
- Legacy meaning: `custom_form.php` reads the field from POST only if the form has the `office_use_only=true` hidden field **and** the submitter opened the page with edit authority; otherwise it writes the default value.
- Render (`_render_system_widget_custom_form($…, $mode)`): with `$mode === 'edit'` + `check_edit_access()` the control is kept and the hidden field printed; for a visitor the control, its `for` label, its help text (`pg_cf_drop_field_hints()`: named in `aria-describedby`, id `<control id>-help`, or a `form-text` left alone in the wrapper, #20442) and the emptied wrapper are dropped (`pg_cf_drop_control_nodes()`, which a template's preview uses too, [[design-preview-forms]]).

- A page built in the visual editor has no edit mode (`get_page.php`), so on it nobody fills such a field: staff do it on the submission in the panel, and the Studio's hint says so.

## What does `pg_cf_apply_field_bindings` do at render?
- A control maps to its row by `name` (`pg_cf_field_map` has lowercase keys); `name` is written to the row id (`[]` for multiple); `id` is untouched (`<label for>` points at it; if missing one is made up).
- Attributes stay as drawn (the save already derived from them). Only: `title` = `validation_message`; `<select>` options are printed from the field (so a list changed on the legacy screen arrives without touching markup); initial value order: liveform -> `?value_<id>` -> `_cf.url_param` -> contact record -> folder name -> default (`custom-form-url-prefill.md`).
- **`required` is stripped on a multi-checkbox group** (browser demands all, server says "at least one"); a single checkbox keeps it. Radio gets it on every input.
- **A rich-text textarea** (row `wysiwyg`) gets `data-pg-rich-text`, its `required` becomes `aria-required="true"`, its prefill is filtered; the page loads the editor (`custom-form-rich-text.md`).
- Nothing is appended under a designed form; the `__submit_label` token falls back to `lang('Submit')` only so old trees are not blank until their first save.
- The `custom form` branch of `get_page_content.php` searches the widget both in `pregion` and in `page_tree_json`: a visual page has no region.

## How is a hint read with its field?
- `pg_cf_link_hints()`, after `pg_cf_link_labels()`: a text with the class `form-text` is named in `aria-describedby` by the one control its box holds, by the fieldset over several; over several controls without a fieldset nobody takes it. A hint without an id gets `<control id>-hint`. Drawn at each request, so running sites have it too (#20476); most templates never wrote the attribute.

Related: docs/memory/designer/custom-form-model.md
