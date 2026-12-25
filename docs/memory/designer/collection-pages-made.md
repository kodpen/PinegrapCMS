---
name: collection-pages-made
description: What "Create" of "New collection with pages" (DO23) makes: one call per thing, the collections' folder closed to visitors, drafts, upload folder, tabs, a stop half way, the closing line
module: collection_pages
---

## What does Create make, and how?
- One call per thing, `designer/collection_pages` op `make` (`pg_coll_pages_make()`, `includes/fn/collection_pages.php`, loaded only there; designers only): the widget row, then the page through `pg_designer_save_page()` (a refused page takes its row back).
- Order: the collection ("<name> collection", a `custom_form` widget, form settings `form_name` + `collection` 1 via `pg_cf_reconcile_page_form()`), the list page (heading + `form_list_view`, cards of Title, first image, first text, each a stretched link), the detail page (`form_item_view`, `title_field` the Title, a reference printed through `__ref`). The detail page then becomes the list's `detail_page_id` (`pg_coll_pages_link_detail()`).
- Closed to visitors: the collection's page is saved, not as a draft, into the private folder its collection pages sit in, else "Content collections" (`pg_coll_pages_folder_id()`, choosers `pg_coll_pages_folder_by_pages()` and `pg_coll_pages_folder_pick()`); the two pages are drafts and the form's uploads go to their folder (`pg_coll_pages_upload_folder()`). The rules and their reasons: `collection-with-pages-folder.md`.
- The Pages window marks a collection's page with the collection icon and a lock ("Closed to visitors").
- Each made page opens as a saved tab (`page_load`, `_pgTabsAddSaved()`), in the chosen group; a new group is made with the first page. No undo step.
- A failure marks its line "not made" with the reason; "Try again" makes only what is missing, "Close" ends on the line naming what there is. A made page deleted since is made again, at a new address; a deleted new collection takes its two pages with it (`collection-pages-hunt.md`).

## What stands round the widget on the list and the detail page?
- The design's header and footer round a `main` (`pg_coll_pages_framed_tree()`, #19772; before it the pages came without them, #19576). A design without a frame (`designer-new-page-frame.md`) gives the heading and the widget alone.
- The editor's list and detail layouts bring a container of their own, so none is put round them: a second one would set the cards in from the heading. A widget whose tree has none (the Workspace assistant's form) gets one.

## What is the closing line?
- `_ncMadeHtml()`: "Made the collection “T” with N fields, the list page “T” and the detail page “T”." (for one that is there: "Made … for the collection “W”."); each name opens its page. Under it, for a collection without items, "Add the first item" (`add_submitted_form.php?page_id=`, a new tab).

Related: docs/memory/designer/collection-with-pages-folder.md, docs/memory/designer/collection-pages.md, docs/memory/designer/page-drafts.md, docs/memory/designer/designer-form-uploads-for-readers.md
