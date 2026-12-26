---
name: designer-content-roles-component-read
description: What a content role reads in the Page Design Studio: what belongs to the pages it may open and the components opened to it; the two functions every call asks, what it costs
---

## What does a content role (manager, user) read in the Studio?
- What belongs to the pages the editor opens for it. An administrator and a designer read everything.
- Components: those on such a page at any depth, those a common region's tag draws there, and those a designer opened to it (`content_editable` with its grant) with what they hold. Without them a page draws without its widgets (once 2 rows of 34).
- A component on no such page is "not there", with the same answer as an id that does not exist.
- A component's places (`usage_all`) are the pages the person may open, and the count is of those.

## What does a content role read of a form?
- On the canvas a content role reads of a form what a visitor of its page sees (`list_form_fields`): name, label, type, an information block's text, the choices typed on the field. Not a field for staff, a hidden input, a default value, the rules, or choices read from other records, which show the general sample.
- Only a form a component it reads is bound to, or the one on a page it opens (`pg_designer_form_read()`); `pg_designer_form_fields_seen()` names what goes out, so a new column stays in until it is added there.
- Without it the canvas showed the general sample text where a designer sees the form's own.

## Which functions answer it?
- `pg_designer_pages_open($user)`: every page `page_load` opens, read once a request; `pg_designer_page_opens($id, $user)` for one. No second reading of folders beside it.
- `pg_designer_components_read($ids, $user)`: those of the ids the person reads, reckoned once for all of them; `pg_designer_widgets_read()` for the widget rows of a request.
- `pg_designer_page_rows_open($rows, $user)`: a chooser's page rows, cut to the pages that open.
- A new call that takes a page or component id asks one of these. Both are in `includes/designer_access.php`.

## Why is a missing page looked up like any other?
- The whole list is read before the id is looked at, so both cases do the same work and give the same body.

## What does it cost?
- Measured on a sandbox with 551 designed pages, the median of 9 calls of `prefetch` for a content role: 8 ms before, 17 to 24 ms after; with 25 MB of page trees 21 to 48 ms. A presence beat: 10 ms before, 12 after. Nothing changes for a designer.

## What stays as it was?
- `note_save` keeps its own check on the page's folder: a draft is refused by the Drafts folder's right, and a note there is a question of its own.
- `lock_release` and `leave` only end the caller's own lock.

Tests: `tests/designer_read_doors_test.php`.

Related: docs/memory/designer/designer-hidden-page-endpoints.md, docs/memory/designer/shared-component-content-editing.md
