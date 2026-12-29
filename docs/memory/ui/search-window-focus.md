---
name: search-window-focus
description: The search window (Ctrl+K) takes the letters typed while it opens: its field is visible and focused before the dialog's shown event, and shown never selects again
---

## Why did the first letters get lost?
- Bootstrap 6 opens a dialog `visibility: hidden` and fires `shown` about 300 ms later. `pg_search_window.js` focused its field only on `shown`, so the first one to three letters typed after Ctrl+K went nowhere, on panel screens and in the Workspace (#23413).

## How does it work now?
- `.pg-search-window[open] .pg-search-window-input` is `visibility: visible` (`backend.src.css`), so the field can take the focus in the dialog that is still hidden.
- `open()` focuses it at once (`takeFocus()`). `shown` does so only when the opening could not: a second selection would have the next key replace what was typed.
- The first letter replaces the last search, whose words stay in the field. Words handed in (`open({query})`) keep the caret at their end.
- `open()` on a window that is already open leaves the caret where it stands.

## What keeps it?
- `tests/search_window_js_test.php`: letters typed before `shown`, and the stylesheet's rule.

Related: docs/memory/ui/search-window.md
