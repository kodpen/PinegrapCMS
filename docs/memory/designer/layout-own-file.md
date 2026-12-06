---
name: layout-own-file
description: Which file draws a page's custom layout (pg_layout_own_file()): the page's own file or the generated layout, a modified page without its file, and a page type change (#13788)
module: layouts
---

## When does the page's own file draw it?
- `pg_layout_own_file()` (`includes/fn/layouts.php`): only while `page.layout_modified` is set, the site is not hosted and `data/layouts/<id>.php` is there; otherwise the generated layout (the page type's template) draws it.
- `render_layout()` (`includes/fn/content.php`) and `pg_layout_read()` (the layout code tab, `edit_page_layout.php`, the custom form converter) both ask it, so the editor shows what the site draws.

## What does a modified page without its file draw?
- The generated layout. A page copied in by the Migration screen, a restored database or a file deleted on the server keeps `layout_modified = 1` without the file; it drew an empty system region with a PHP warning and the tab showed an empty text (#13788). Saving the generated text there marks it unmodified as usual.

## What does a page type change do to the layout?
- Sets `layout_modified = 0` (`pg_layout_type_change_sql()`), on the page screen (`edit_page.php`) and the Pages list's quick type edit (`pg_page_quick_type_write()`, `includes/fn/list_table_edit.php`). A layout edited for one type is that type's template with its variables; included for another it drew the wrong markup and PHP warnings (#13788).
- The file stays until a save writes or removes it; with the flag off nothing reads it.

## Tests?
- `tests/layout_own_file_test.php`.

Related: docs/memory/designer/layout-code-tab.md
