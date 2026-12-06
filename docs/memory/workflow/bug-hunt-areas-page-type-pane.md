---
name: bug-hunt-areas-page-type-pane
description: Bug hunt of the designer's Page Type pane (includes/fn/page_type_pane.php, edit_page.php?properties=1): what it found and fixed, what read clean
module: page_type_pane
---

## Which area did the hunt read?
- `includes/fn/page_type_pane.php`, its endpoint in `edit_page.php` (`?properties=1`), the classic save that shares its helpers, the pane in `style_designer.src.js` (`_sdPageType*`) and `tests/page_type_pane_test.php`.
