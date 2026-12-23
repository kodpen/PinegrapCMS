---
name: page-type-pane-shown
description: Designer Page Type pane: why it never showed (the page object had no page_type), what else reads that field, the type name on a refusal, "Saving…", picker boxes in the light scheme
module: page_type_pane
---

## Where does the editor's page object get its type?
- `pg_designer_load_pages()` and `designer_screen.php` send `page_type`; `_pgPageFromRow()` and `_pgTabsAttachLoaded()` copy it, as they copy every field by name. A field only sent by the server does not reach the editor.
- Symptom fixed (#18181): the "Page Type" item of Settings stayed hidden for every page, so a classic page in a design had no way to its type's settings.
- New pages, duplicates and copies carry no type: the server makes them standard.
- The same field is read by the comments widget's thread, "Suggested groups" of the tabs and `_pgShowsRecord()` (no "View page" for a catalog detail, form item or calendar event page).

## What was checked with every page type?
- On a sandbox, a page of each type: a Save of the untouched pane left the type's row, its calendars and list views as they were. One exception is a rule: a Photo Gallery's stored 0 columns becomes 4 (`ui/page-form-count-defaults.md`).
- The pane's Save leaves the design's unsaved work alone, and the design's Save reads none of the pane's fields.
- A setting changed in the pane but not saved is dropped when another page's tab opens; the design's Save or Publish does not store it.

## What does the pane say?
- The heading names the type on a refusal too (`page_type_name` in each of those replies); it kept the type of the page looked at before.
- While Save runs its status line says "Saving…".
- Page picker boxes take the Studio's input ground in `style_designer.css`: the panel's token is white in the light scheme, under light letters.

## Tests?
- `tests/page_type_pane_test.php`.

Related: docs/memory/designer/page-type-pane-in-designer.md, docs/memory/designer/studio-button-busy.md
