---
name: collection-pages-hunt
description: Bug hunt of "New collection with pages" (designer, DO23), 2026-12-18: what was fixed, what read clean, what was left
module: collection_pages
---

## What was fixed?
- A list or detail page could be made for a collection in the recycle bin: `make` read only the `custom_form_pages.collection` flag, which a deleted collection keeps. Now `pg_coll_pages_collection_alive()` (pure) asks for the page, outside the bin, and the flag; else "The collection could not be found."
- "Try again" after a made page was deleted from the Pages window: the window still counted it as made. Now `_ncGone()` (pure, part `collection`) forgets a made page the design no longer has (host `has()`), and a new collection's gone collection takes its list and detail page with it, so no page stays bound to a binned collection. A page made again moves off its old address (`_ncFree()`), which the binned page keeps.
- Only a page the editor added as a tab (`made.tab`) is taken for gone: one whose `page_load` failed is still made.
- A list page made again after its detail page had no detail page: the list's config now gets `detail_page_id` of the detail page made before (the server link `pg_coll_pages_link_detail()` runs only when the detail page is made after the list).
- A numbered address passed 100 characters ("-2" on a 100-character slug) and the save refused it: `pg_coll_pages_numbered()` and `_ncFree()` cut the base to fit.
- Tests: `tests/collection_pages_hunt_test.php`.

## What read clean?
- Rights: `collection_pages` is not in the content roles' allow-list (`$content_ok`), so only a designer (role 1) or an administrator calls it; CSRF by `validate_token()` at the endpoint's top.
- A lost answer and "Try again" makes no second collection (the name check) and no second page (the address check); the person meets the refusal instead.
- Addresses: the page save refuses a taken name, a file or short link of that name, a reserved language name and `? % +`; `pg_coll_pages_taken()` asks the same. Names shown in the window and the closing line go through `esc()`; every text is `_sdT()` or `lang()`.
- The collection's widget row and form, the detail page's `title_field` and the list's card links; the folder choice (`collection-with-pages-folder.md`).

## What was left?
- A collection name check folds case with `mb_strtolower()` / `toLowerCase()`, so "İstanbul" and "istanbul" count as two names (Turkish dotted I).
- A page deleted outside the editor (classic Pages screen) is not seen by `_ncGone()`; the server still refuses a binned collection.

Related: docs/memory/designer/collection-pages-made.md, docs/memory/designer/collection-pages.md
