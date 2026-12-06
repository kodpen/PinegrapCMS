---
name: page-type-pane-type-changed
description: Designer Page Type pane: a save names the type it loaded; a page whose type changed elsewhere meanwhile is refused (409) and the pane reloads, so the new type's settings are not emptied (#13896)
module: page_type_pane
---

## What does a pane save post besides the fields?
- `page_type`: the type of the pane's load (`_sdPageType.pageType`, set from the GET reply's `page_type` in `_sdPageTypeLoad()`), appended by `_sdPageTypeSave()`.

## What does the endpoint do with it?
- `pg_page_type_pane_request()` checks it after the page lock and before any field is read: `pg_page_type_pane_type_changed($posted, $stored)` is true when the post names another type than `page.page_type`, or none (not a string, empty). Then 409 with `type_changed: true` and "This page's type was changed elsewhere, so nothing was saved. The pane now shows the settings of its new type." Nothing is written.
- The editor then sets `_sdPageType.pageId = 0` and calls `_sdPageTypeLoad()`, so the pane draws the new type's fields (or its "no settings" notice).

## Why?
- Symptom fixed (#13896): with the pane open on a Catalog page, the type set to Custom Form in the Pages list (Page Type cell), Save in the pane answered "Saved." and emptied the custom form: the form switched off, its name, e-mails and confirmation cleared.
- The endpoint saved the posted fields as the stored type; `pg_page_form_type_properties_from_post('custom form', …)` read none of the catalog fields and wrote its empty defaults.

## Tests?
- `tests/page_type_pane_test.php`: `test_page_type_pane_type_changed` (the pure check) and `test_page_type_pane_save_names_the_loaded_type` (refused before the fields are read; the save posts the loaded type).
