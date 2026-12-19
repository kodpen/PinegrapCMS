---
name: design-templates-from-design-hunt
description: Bug hunt of templates made from a design (2026-12-19): the pg_dtc_* export, the design_template rows, opening, Publish and deleting one; what was fixed, what read clean, what is left
module: design_templates_custom
---

## Which area was it?
- `includes/fn/design_templates_custom.php` (the `pg_dtc_*` export, the `design_template` rows, `pg_design_template_custom_delete()`), and the parts of `includes/fn/designer.php` and `includes/panel/designer.php` that open, publish and discard one.

## What was fixed (#17005)?
- My Account's "one form" (`filter_form_id`, a form page id) stayed the source design's id: a design made from the template listed the submissions of the source design's form. `pg_dtc_tokenize_config()` writes it as `{{tab:<key>}}`, as `form_id`.
- A widget setting that names a page by its name stayed the source page's name; opening the template names a taken page `search-2`, so the new design's Tag Cloud searched on the source design's search page. `pg_dtc_is_page_name_setting()` (`search_page_name`, `catalog_listing_page_name`, `source_page`) writes `{{page_name:<key>}}`; `_pg_tpl_fill()` gives the name the page got (`$vars['page_names']`), '' for a page the site did not get.
- A component made by a template and shown only by a pop-up (Auto Dialogs, `auto_dialogs.component_id`) counted as unused: deleting the template or leaving its tabs deleted it, opening the template again rewrote it with the template's layout. `_pg_tpl_used_shared_ids()` takes the pop-ups' components (`_pg_tpl_pop_up_component_ids()`), and so `_pg_tpl_row_in_use()` and `_pg_tpl_used_rows()`.
- Tests: `tests/design_templates_from_design_hunt_test.php`.

## What read clean?
- Roles: make, delete and Publish ask role 0 or 1 themselves; the `designer` panel action lets a content role only through its allow-list, which has none of `template_from_design`, `template_delete`, `template_discard`.
- Ids: `pg_design_template_custom_get()` and the delete read only `custom-<digits>`; a shipped id is refused by name; `pg_design_template()` takes only `[a-z0-9-]`.
- Delete: the rows' `template:custom-<n>/` and `template_origin` match ends with the slash, so `custom-1` never takes `custom-12`'s rows; a published design's rows are placed and stay.
- Widget settings hold no secret (no key, token or password setting); page addresses inside settings are not written (no URL setting exists).
- Size: `template_json` is LONGTEXT; a write past `max_allowed_packet` fails the insert and answers "could not be saved".
- The same-request cache: the panel answers from `pg_design_template_custom_get()`.

## What was left?
- Watchers managed by the record's sender is not a template key, on purpose (`pg_design_template_page_comments()` says it stays off).
- A page title or meta description holding the site's name keeps it as text: titles are not filled on opening, for any template.
- A form's fee product (`payment.product_id`) and an e-mail page outside the design keep their ids: right on the same site; the Migration maps what it can.
