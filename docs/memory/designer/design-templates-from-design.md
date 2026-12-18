---
name: design-templates-from-design
description: Templates made from a design (2026.4.8): design_template table, custom-<n> ids, same shape as a template file, the pg_dtc_* placeholder export, assets, deleting, the same-request cache trap.
---

## Where are they kept?
- `includes/fn/design_templates_custom.php`, table `design_template` (2026.4.8; `pg_design_template_custom_ready()`), id `custom-<row id>`. Made from the designs home menu ("turn into a template": `designer/template_from_design` → `pg_design_template_from_style()`), deleted from the template dialog (`designer/template_delete`).
- `pg_design_templates()` merges the shipped files (`'builtin' => true`) and these rows (`builtin` false, listed after the files; only these can be deleted). The array has exactly the shape a template file returns, so `pg_design_template_prepare()` and `pg_design_template_install()` do not tell them apart, and the JSON can be carried to another site as it is.
- Deleting one discards the rows it left behind when opened and never published (`pg_design_template_discard()`); designs made from it keep everything.

## How are its placeholders made?
- The `pg_dtc_*` helpers are the reverse of `_pg_tpl_fill()`, without the database: a page address → `{{page:<key>}}` (alone or followed by `?` / `#`; an address that only starts the same way is left), page ids in widget and form settings and a link's `_bindParams` page of the design → `{{tab:<key>}}` (its params untouched), folders → `{{folder:<key>}}`, contact groups → `{{contact_group:<key>}}`, a value equal to the site name → `{{site_name}}`, the year after © → `{{year}}`. Exact matches only. Every placed component becomes `props.templateWidget` or `props.templateShared`.
- A form widget's `form_id` (the page of the existing form it shows, read before `custom_form_page_id`) is a page id like any `*page_id*` setting (#14017; before it a design made from the template posted into the source design's form). A form control's row ids (`_cf.ids`, page id => field id) are left out: kept, the widget counted the source design's pages as its own ("This form stands on 2 pages").
- A placing `shared_ref` keeps what the place sets beside `templateWidget` / `templateShared`: `placement` (a widget's narrowed content), `_place` and `_variant` (per-place values, `component-overrides-overview.md`), listed in `pg_dtc_place_prop_keys()`; `_pg_tpl_link_widgets()` keeps them when the template opens (#14017).
- A folder's access travels as it is (public, guest, registration, membership, private) through `pg_dtc_folder_access()`, which `_pg_tpl_folders()` reads too; before #14017 a members-only or guest folder became public.
- A page form carries its structured data settings: `schema_type` with the editor's settings, and `schema_author` read apart (`pg_dtc_form_schema_author()`: `organization` or `field:<name>`, left out for the contact), so Publish writes both into the new form (`tests/design_template_form_schema_test.php`).
- The design's CSS, JS, fonts, head code and body classes travel in the `'assets'` entry: `add_system_style.php` puts them into its hidden fields, install hands them to `save_system_style()`. Asset `pages` become `key:<page key>` (`design-asset-records.md`).
- The editor's notes on a node (`props._notes`, `_notes_by`, `_notes_at`) are dropped by `pg_dtc_tokenize_tree()` with `_id` and `_expanded`: before PR #5976 a template carried the notes' text and the staff names to every site it was opened on.
- A node a component's variant or option names keeps its `_id` (`component-overrides-hunt.md`).
- A new key added to the template array is added to this export too, or templates made from designs lose it.

## What trap does the template list hold?
- `pg_design_templates()` caches its list in a `static`: a template written in the same request is not in it. Read it with `pg_design_template_custom_get('custom-<n>')` or `pg_design_template()`, which reads one template alone (`design-template-read-alone.md`).

Related: docs/memory/designer/design-templates-file-format.md
