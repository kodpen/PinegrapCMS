---
name: bug-hunt-areas-workspace-home
description: Bug hunt of the Workspace Today page (overview, includes/workspace/home.php and its cards in workspace.js): what it read, the faults it fixed
---

## What was the area?
- The Workspace's first page, Today (`?view=home`): `includes/workspace/home.php` (`ws_home()` and what it gathers) and its cards in `assets/js/workspace.js` (`drawHome()`, `homeWaiting()` … `homeAbout()`). Page described in `workspace/workspace-today-page.md`.
- Tests: `tests/workspace_overview_test.php`, `tests/workspace_today_test.php`.
