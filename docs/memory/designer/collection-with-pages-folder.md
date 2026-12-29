---
name: collection-with-pages-folder
description: Where "New collection with pages" (DO23) puts what it makes: the collection's page in its collections' private folder ("Content collections"), the two pages as drafts, the upload folder
---

## How is the collection's page closed to visitors?
- Architect (2026-11-26, agent channel request 3011): by a private folder, as the templates' collection forms ("blog_new", "dish_new") sit in their template's private folder.
- Architect (2026-12-01, #12751): a folder made new is named "Content collections" (Turkish "İçerik koleksiyonları"), through `lang()`. Not "Collections": that key is the ERP's word for payments received, so it showed "Tahsilatlar" / "Zahlungseingänge".
- Found first by the pages, not the name (`pg_coll_pages_folder_by_pages()`): the private folder directly under the top folder, outside the recycle bin, holding the most collection pages (a tie goes to the older one). So a site whose folder is "Tahsilatlar", in another language or renamed by hand keeps one folder.
- Else the private "Content collections" folder directly under the top folder, named so in any offered language (`pg_lang_wordings()`); else one is made by that name, the way `pg_page_draft_folder_id()` makes the Drafts folder.
- The code renames no folder: a site keeps "Tahsilatlar" until a person renames it. No config column and no schema change.
- A folder that is not private is not taken, nor one in the recycle bin, nor the Drafts folder; the last two by their ids (`pg_page_off_site_folder_ids()`), whatever their names.
- After the save the make reads the page's folder again (`pg_coll_pages_folder_kept()`): where it is not private, by its own setting or its nearest parent's, the page and its widget are deleted and the window says the collection was not made.

## Is the collection's page a draft?
- No. It is saved into the collections' folder at once: it is never on the site, so a draft would only ask for a Publish that publishes nothing, and staff add items straight away.
- The save goes through `pg_designer_save_page()` with `page_draft` off and `page_folder` the collections' folder; no direct write of `page.page_folder` (`tests/prototype_approval_hold_test.php` lists those).

## What state do the list page and the detail page start in?
- Drafts, as every page the editor creates (`page-drafts.md`). Their folder to return to is the one "Add Page" gives a new page of that design.
- They reach the site only through Publish, past its holds. The Pages window shows them as drafts, as today.

## Where do an Image or a File field's uploads go?
- To the two pages' folder to return to, never to the collections' folder: an upload in a private folder stays closed to readers whatever a widget prints (`designer-form-uploads-for-readers.md`), so the list would show no picture.
- The check that zeroes a folder the operator may not edit stays as it is.

## Who adds items?
- Whoever opens a private folder today: an administrator, a designer, a manager, anyone else by the folder's rights. No new right.

## What about a collection that is there, and a stop half way?
- "One that is there": the collection's page is not moved, renamed or changed; only the two pages are made, as drafts. Where its page stands is told in the Pages window: `collection-page-open-line.md`.
- A stop half way keeps the collection's page where it is; "Try again" makes no second folder and no second collection.
Related: docs/memory/designer/designer-options-collection-drawing.md, docs/memory/designer/designer-options-collection-drawing-made.md, docs/memory/designer/page-drafts.md
