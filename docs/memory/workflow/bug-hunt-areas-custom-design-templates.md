---
name: bug-hunt-areas-custom-design-templates
description: Bug hunt of templates made from a design (includes/fn/design_templates_custom.php, 2026-12-06, #14017): four fixes, what read clean, what was left
module: design_templates_custom
---

## What was looked at?
- `includes/fn/design_templates_custom.php` whole: the store (save, get, delete with its leftovers), the `pg_dtc_*` export helpers, `pg_design_template_build()`, against what opening a template reads (`pg_design_template_prepare_from()`, `_pg_tpl_fill()`, `_pg_tpl_folders()`, `_pg_tpl_link_widgets()`, `pg_design_template_page_comments()`) and the Migration's use of the export.

## What was fixed?
- A form widget's `form_id` (existing form) kept the source page's id: submissions of a design made from the template went to the source design's form.
- A members-only or guest folder was exported as public (and the install did not know guest): `pg_dtc_folder_access()`, one helper for both sides.
- A place's own settings were dropped twice (export and opening): a widget's `placement`, a component's `_place` and `_variant`; every place showed the defaults.
- A form control's `_cf.ids` travelled: the form widget of the new design listed the source design's page under "This form stands on 2 pages".
- The behaviour now: `designer/design-templates-from-design.md`.

## What read clean?
- Page keys (home first), address and `{{site_name}}` / `{{year}}` placeholders, `_bindParams` and `_cf.ref` pages, widget and form page settings, contact groups, the folder chain, asset `key:` pages, comments, the schema author, the store's key race, delete of a shipped template.

## What was left, and why?
- The delete and `_pg_tpl_widget_row()` find a widget's `template_origin` with a LIKE on the unescaped `custom-<n>/`; a config re-encoded without `JSON_UNESCAPED_SLASHES` (`collection_pages.php`) writes `custom-<n>\/` and its unused row is not discarded. Small: only unpublished leftovers.
- A form's fee product (`payment.product_id`) and ids outside the design travel as they are, as the export's comment says of product groups: on another site they name whatever has that id. Changing it is a product decision.
- `_pg_tpl_preview_tree()` draws a component without its place values; preview only.
