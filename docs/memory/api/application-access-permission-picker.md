---
name: application-access-permission-picker
description: Application Access permission picker as rails: a None / Read / Write rail an area, its rows on opening, "Custom", search, None, All read, All write, "What this application can do"
---

## Where is the picker drawn?
- `includes/api/app_permissions_view.php`: `api_settings_permission_rows($prefix, $id_prefix)` draws it for the application's window (`d_scope`) and New application's step 2 (`n_scope`); the first copy brings its `<style>` and scripts (`assets/js/pg_reach.js`, `assets/js/api_app_access.js`, no bundle).
- Posted names are `scope[<group>]` with '', `read` or `write`, as before the rails: the save, the starting points (`START_CARDS`) and the window's `setRadio()` read them unchanged. `api_app_posted_scopes()` turns them into the stored scopes. An area's own radios carry `form=""` and are never posted.

## How is a permission chosen?
- One row an area, in the order of `api_app_permission_areas()`: icon, name, a line of what it covers, and a rail (`pg_reach_scale()`) under the heads None, Read, Write. Before, about forty rows of three buttons stood open at once.
- The area's rail sets every row of it. A row that only reads stops at Read; a row that only writes stays at None for Read. It asks nothing.
- The chevron opens the rows, each with its line, the "Moves money" pill and its own rail. A row that only writes keeps the Read column empty.
- An area whose rows differ has a striped rail with no stop chosen and "Custom · {n} of {m}", which describes the rail to a screen reader; a row's change says the area's new state in a live region.
- `api_app_area_choice($groups, $choices)` gives an area's level or `custom` (pure; twin `pgAppAccess.areaChoice()`).

## What do None, All read and All write do?
- What every area's rail would do (`api_app_bulk_choice()`, twin `bulkChoice()`). "All write" gives a row that only reads its read; the button "All" did the same and is gone (`workflow/decisions-made-panel-28.md`).
- "All write" asks first ("Give permissions that move money?") when it would newly tick rows that move money, and names how many and which.
- With a search typed, a chip and an area's rail act only on the rows shown. The search opens the areas with a hit and hides the others; cleared, each area is open or shut as before.

## What does "What this application can do" say?
- An area a line, in the words of the list's tiles ("Store: writes, moves money"), under it the names of its granted rows that move money. It stands beside the picker where the picker is 800 px wide or more, else under it: the application's window (980 px) has it beside, New application (760 px) under. The sticky bar takes the dialog's ground (`--bs-dialog-bg`) or, in a drawer, `--pg-surface-1`.

## What changes on a phone?
- Under 560 px of the picker's own width a rail takes a line of its own, 44 px high, and only the heads None, Read, Write stay in sight while scrolling; the search and the chips scroll away.

## How does a new permission get its area?
- `api_app_permission_area()`: the group's own `'area'`, else `api_app_permission_area_keys()`, else the area of the group its scope is named after (`campaigns:sms` goes to that of `campaigns`), else Site. `tests/api_app_permissions_view_test.php` fails when a group has none of the first three, no icon or no line.
- "Moves money" follows the routes marked `moves_money` (`api_app_permission_money_scopes()`).

## What did it not take on?
- A permission the owner's account lacks is not shown off; the API caps the key at the owner's rights (`external-api-authorization.md`).

Related: docs/memory/api/application-access-list-tiles.md, docs/memory/workspace/data-site-access-grid.md
