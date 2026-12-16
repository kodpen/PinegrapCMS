---
name: designer-activity-page-search
description: History's Activity tab, the Page chooser's search: Turkish i letters folded, so a page named with a capital İ is found
---

## How does the Page chooser's search compare names?
- `PgDesignerActivity.pages()` folds the typed search and each page name the same way: `İ`, `I` and `ı` read as `i`, then lower case. "ile" finds "İletişim", "İLETİŞİM" and "ILETIŞIM" find it too, "hakkimizda" finds "Hakkımızda". Other letters (ş, ç, ğ, ö, ü) stay as they are.

## Why?
- JavaScript lowers `İ` to `i` and a combining dot, so before the fold a page whose name held a capital İ was missing from the search for any search but the exact capitals (designer bug hunt).

## Where is it tested?
- `tests/designer_activity_js_test.php`, `test_designer_activity_js_pages_search_turkish_i`.

Related: docs/memory/designer/designer-activity-tab.md
