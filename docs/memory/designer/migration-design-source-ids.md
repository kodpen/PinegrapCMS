---
name: migration-design-source-ids
description: Migration screen Designs switch: a carried design's page and folder numbers outside the design are mapped through the classic copy or dropped, never kept
module: site_migration
---

## Which source numbers does a carried design keep?
- None outside its own placeholders. Architect (2026-12-19), agent channel message 3849: a link never opens a wrong page on the target.
- The export keeps the source's number of a page or folder outside the design (`_pg_dtc_tokenize_props()`, `pg_dtc_tokenize_config()`, form and comment settings); "Convert to template" stays on the same site and keeps it. Only the Migration's install call translates.
- `pg_migration_import_design()` runs `pg_migration_design_source_ids()` with the classic copy's page and folder maps (source id => target id) before the install. A number the map holds becomes the target's; any other (page not carried, in the Recycle Bin, a draft, a page of another design) becomes 0: the link keeps its typed address as fallback. A numeric value counts as a source number whatever version the source runs; `{{tab:}}` / `{{folder:}}` placeholders are untouched.
- Places read: `props._bindParams.*.page_id`, `props._cf.ref`, props keys holding `folder_id` (pages, widgets, shared components), widget settings `*page_id*` / `form_id` / `*folder_id*`, a form's notify/confirm pages, the comments e-mail page, My Account's `filter_form_id`.
- A contact group, product group, calendar or fee product number has no map and is always dropped and counted: `migration-design-outside-page-links.md`.
- The classic copy runs before the designs in `migration.php`, so the maps are complete at install time. The design's report line (`pg_migration_design_notice()`) adds "N link(s) pointed to a page that was not carried." (dropped `_bindParams` page numbers only) and the pages that held them (`migration-design-not-set-widgets.md`).
- Every count in that line takes `{suffix:1}`: "with 1 page", "1 link", "1 setting" in the singular (#16634); a count of 0 adds no sentence.

Related: docs/memory/designer/migration-carries-designs.md
