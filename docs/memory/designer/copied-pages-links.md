---
name: copied-pages-links
description: Pages copied together (Duplicate Folder, a File Manager paste, a design's Duplicate) lead to one another: which settings move to the copies, what still names the original, the record comments left out
module: page_copy_parts
---

## Where does a copied page lead?
- To the other copies. `pg_page_copy_relink($page_map, $folder_map)` (`includes/fn/page_copy_parts.php`) runs once every page is copied: `duplicate_folder()`, the File Manager's paste (`pg_explorer_handle_paste()`, subfolders included) and `duplicate_style.php`.
- Before (#19084), each setting kept the original's number: a school that copied last term's folder had a new form that went on to the old confirmation page, a list that showed last term's applications, and a link that opened the old form.

## Which settings move?
- `pg_page_copy_link_columns()` names them by table: `page` (a form's confirmation, return, e-mail and start pages; the form and the item page of a form list view; a calendar's event page; the next pages of the order pages), `folder` (the private folder a form opens, a field's or a choice's upload folder, a search page's folder), `field` (what a list orders, filters and browses by, a directory's subject). A new column that names one of these is added there.
- A visual design page's links by page id: `_bindParams.*.page_id` in the tree and `data-pg-page-link` in the drawn body.
- A number moves only when what it names was copied in the same run. Anything else goes on naming the original.

## What does not move?
- One page alone (Duplicate Page, an experiment's variant, a page version): its settings stay as they are.
- A system widget: its settings are in the shared component, which the copy shares with the original, so a list widget on a copied page shows the original's form until it is set again.
- Links typed as an address (Duplicate Folder's Find & Replace is for those), contact groups, products, offers, calendars and events, an application programme (the copied form has none and takes entries at any time).

## What happens to the comments on a record page?
- Comments about the page itself are copied. Those about the original form's records are not kept once the copied page shows the copied form: it cannot open those records.

Tests: `tests/page_copy_parts_test.php`.

Related: docs/memory/designer/custom-form-page-copy.md, docs/memory/designer/record-copy-hunt.md, docs/memory/ui/duplicate-folder-hunt.md
