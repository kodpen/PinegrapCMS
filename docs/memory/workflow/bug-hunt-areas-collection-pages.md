---
name: bug-hunt-areas-collection-pages
description: Bug hunt of "New collection with pages" (2026-12-01, #12750) on a sandbox at 1,440 and 390 px; a card's second link and the phone sheet fixed, issue #12751 for the folder name
---

## What was the area?
- `collection-pages` of `bug-hunt-areas-12.md`: `includes/fn/collection_pages.php`, `collection_rows.php`, `widgets_lists_tree.php`, the part `assets/js/style_designer_collection.js` and its rules in `assets/css/style_designer.css`.
- Walked on a `setup_sandbox.sh` instance in headless Chromium, panel in Turkish: a design saved, the Pages window's last row, a new collection of five fields (Title, Image, Rich text, Option set, Number), then "One that is there"; items added on Add Submitted Form; the made list and detail pages opened on the site.

## What did it fix?
- A made list page showed two links on every card: the starter's own "See the Details" button and the "Open" link `_ncLinkCards()` added (read "Açık", the state, in Turkish). It now adds `stretched-link` to the card's own link to the item and adds a link only to a card without one.
- On a phone the window had no Next, Back, Create, Done or Try again: the sheet rule hiding the key hints line (`.sd-pw-sheet .sd-pw-foot`) hid the collection view's button line, which carries that class too. The rule now skips `.sd-nc-foot`.
- On a phone a field's kind button cut "Option set" and "Rich text" and pushed its arrow out of sight, and Create wrapped under Back. On the sheet the kind column is as wide as the name, the kind text 14px, the footer's note on its own line.
- Tests: `tests/collection_pages_test.php` (`card_link_once`, `phone_keeps_buttons`, `phone_fields_fit`).

## What became an issue?
- #12751: the collection's private folder is named by `lang('Collections')`, which Turkish reads as "Tahsilatlar" and German as "Zahlungseingänge" (the ERP's money collected). The fix needs another English name than the one `designer/collection-with-pages-folder.md` records.

## What read clean?
- The make order and its answers, the folder made once and found again, the uploads into the top folder, the option values stored, the list's `detail_page_id` set to the made detail page, `title_field` the Title, the closing line and "Add the first item".
- "One that is there": the collection list with fields, items and pages, only the two pages made, the collection untouched.
- Read without a fault: `pg_coll_pages_check()`, `pg_coll_pages_make()`, `pg_coll_pages_link_detail()`; the rows checks and writes of `collection_rows.php` (`pg_coll_rows_check_row()`, `_check()`, `_write()`, `_db_ops()`, the outside refusal and held rows); the tree sources of `widgets_lists_tree.php`.

## What was not reached?
- A reference field pointing into another collection, a rows field on a record screen, the tree lists on a live page, "Try again" after a failed make.
- Seen and left, outside the area: a pick list field of a made collection has no empty first choice on Add Submitted Form, so an item always takes the first option; the detail page shows the image placeholder for an item without a picture.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-12.md, docs/memory/designer/collection-pages.md
