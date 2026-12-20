---
name: command-palette-hunt
description: Bug hunt of the panel search box (Ctrl+K): what was fixed, what read clean, what was left
---

## What was hunted?
- The panel search box as a whole: `pg_panel_backend_search()` (`includes/panel/search.php`), the chips (`includes/fn/panel_screens.php`), the record results, their ranking and paging, and the box in `backend.src.js`.
