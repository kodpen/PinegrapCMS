---
name: workspace-flows-assist-area-keys
description: The fourteen areas of the assistant box's Permissions tab by key and label (Page information … Workspace): change kinds, actions, narrowing, default level
---

## Where is the list?
- `ws_assist_area_rows()` in `includes/workspace/assist_areas.php` (kinds, actions, ready, narrow); labels and help lines in `ws_assist_areas()`. Levels, presets and the gate: `workspace-flows-assist-areas.md`.
- A kind in no area is read with the run's actor's right and never changed by a job. All fourteen areas are ready.

## Which areas, in the tab's order?
- `page_info` "Page information" (title, description, search): `page` update. Narrowed to a folder.
- `page_text` "Page text" (the words in the visual designer): `page_text` update. Folder (`workspace-flows-assist-page-text.md`).
- `page_new` "New page" (always opened as a draft): `page_new` create, `page_publish` update. Folder (`-page-new.md`).
- `records` "Blog and collection records" (update, new record): `form` update, `record_new` create. Narrowed to forms (`-record-new.md`).
- `form_new` "Creating forms and fields": `form_new` create (`-form-new.md`).
- `translations` "Translations": `translation`, `record_translation` update. Narrowed to languages (`-translations.md`).
- `comments` "Comments" (answer, publish, hide): `comment` update. `redirects` "Redirects": `redirect` update (`-upkeep.md`).
- `files` "Files": `file` update and create.
- `page_design` "Page design" (layout, sections and look in the visual designer): no change kind. Folder (`-page-design.md`).
- `makes` "Pictures and designs" (and documents, kept in the box's folder): no change kind; Off or Makes (`-made.md`).
- `products` "Products and stock": `product`, `stock`, `offer` update; `product_group` update, add, remove; `product_new` create; `variant_set` read only.
- `review_dates` "Review dates": `review_date`, `record_review_date` update; named "Review date of a page" and "Review date of a record" in every list of kinds (#21044).
- `workspace` "Workspace" (task, note, calendar event): `task` update and create (`-work.md`), `task_note` and `note` create, `calendar_event` update and create.
- A deletion only with the box's "Changes that cannot be undone" (`tier3`) on, where the catalogue has one (`-applies.md`).

## Which level does an area start at?
- Owner (2026-12-03): the default level is "Proposes" (`workflow/decisions-made-workspace-63.md`).
- A new box and a box saved before the tab read as the preset "Content editor": `page_info`, `page_text`, `page_new`, `records`, `translations`, `comments` at propose, `page_design` at propose, `makes` at Makes, the rest at read (`ws_assist_area_defaults()`); the site's ceiling still lowers them at the gate.

Related: docs/memory/workspace/workspace-flows-assist-areas.md, docs/memory/workspace/workspace-flows-assist-overview.md
