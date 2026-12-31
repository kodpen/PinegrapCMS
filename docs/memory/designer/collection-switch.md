---
name: collection-switch
description: Where a form's "Use as a collection" switch is drawn (Custom Form, Form List View and Form Item View widgets, System Region, legacy page), who may turn it, the convert fix
module: collections
---

## Where is "Use as a collection" drawn?
- Custom Form widget, Page Design Studio (Form "New form — this page's form"): the Collection row beside Record addresses, kept in the page's form settings (`p.formSettings.collection`) and written by `pg_cf_write_form_settings()`.
- Form List View and Form Item View widgets: a Collection row under the Form picker of the System Widget section, for the form the widget shows, with the Custom Form widget's hint.
- System Region of a classic custom form page opened in the Page Design Studio (the page's own region, beside Edit layout (PHP) and Convert to design elements): the same row for the page's form, with the legacy page's hint (fields get a kind only after conversion). After "Convert to design elements" the Custom Form widget it places shows its own Collection row under Custom Form Settings.
- Legacy Custom Form page properties (Create Page / Edit Page, `includes/forms/page_form.php`): under Enable Pretty URLs (`pg_page_form_collection_switch()`).
- All three write `custom_form_pages.collection`, and only when `pg_coll_ready()`. No field kind is set: a legacy form made a collection keeps its fields as they are; kinds stay designer-only.

## Who may turn it from a list or detail widget?
- A person with edit rights to the folder of the form's page, role 3 or above (`pg_coll_switch_allowed()`, `pg_coll_switch_may_set()` through `pg_form_person_may_change()`), the rule the form's Fields screen uses. `list_custom_forms` gives each form `may_collection`; the row is drawn only when it is 1.

## How is it saved?
- The editor keeps a turned switch in `_swFormColl` (form page id → 1 / 0), an unsaved change of the page it was turned on (`designer-publish-sheet-form-switches.md`), and posts it with the save of that page as the hidden field `form_collections`.
- `includes/designer_screen.php` reads it with `pg_coll_switch_flags()` (positive ids, at most 100) after the page forms are reconciled and writes each with `pg_coll_switch_set()`, which checks the right again. A form that the same save writes as a page's own form with a `collection` setting is skipped: that page's switch wins.
- The reply's `form_collections` names the forms written; a refused one makes the editor reload the forms list.
- A form that is an open tab's own form is written into that tab's form settings instead.

## Why can the legacy page save not wipe it?
- The page save writes `collection` only when the hidden `custom_form_collection_shown` is posted: the list's type change and other saves of the page keep what the form holds.

## What broke "Convert to design elements"?
- The `layout_code` convert endpoint (`includes/panel/designer.php`) called `generate_form_layout_content()` without loading `generate_layout_content.php` on a page with a saved layout: a 500, shown as "Network error" (#14919). It now loads the file first.

## Why?
- Issue #14919: a legacy custom form had no switch anywhere, so the Workspace assistant's new-record jobs (`pg_rec_new_form_row()`) and the Page Design Studio's "New post" refused it with "make the form a collection", which the panel gave no way to do. The owner asked for the switch on the list output too.

Tests: `tests/collections_switch_test.php`.
