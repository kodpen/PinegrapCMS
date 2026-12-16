---
name: designer-select-page-search
description: The designer's Select Page window (a page of another design added as a tab): its search folds the Turkish i letters, so "ile" finds "İletişim"
---

## How does the Select Page window's search compare pages?
- `_pgTabsPickRows(pages, query)` in `assets/js/style_designer.src.js` keeps the pages whose name or title holds the typed search. Both sides are folded alike: `İ`, `I` and `ı` read as `i`, then lower case; the spaces typed around the search are left out. "ile" finds "İletişim", "İLETİŞİM" and "ILETIŞIM" find it too, "hakkımız" finds "Hakkımızda". Other letters (ş, ç, ğ, ö, ü) stay as they are.

## Why?
- JavaScript lowers `İ` to `i` and a combining dot, so before the fold a page whose name or title started with a capital İ was missing for any search but the exact capitals, and a trailing space emptied the list (designer bug hunt). The same fold is used by History's Activity Page chooser (`designer-activity-page-search.md`).

## Where is it tested?
- `tests/designer_pick_page_search_test.php`, `test_designer_pick_page_search_turkish_i`.

Related: docs/memory/designer/designer-activity-page-search.md
