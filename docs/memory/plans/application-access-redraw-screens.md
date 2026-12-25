---
name: application-access-redraw-screens
description: Screens of plans/application-access-redraw.md in words: the list's Access column of area tiles (AR1), the permission picker as rails (AR2), the application's window and its tabs (AR3)
---

## AR1: how does the list show what an application may do?
- Columns: Application (tile, name, kind line), Access, State, Last used, 24 hours. The pills of permission groups go.
- Access is seven small tiles, one an area in the picker's order (`api_app_permission_areas()`: Store, Storefront, Content, Design, Workspace, Accounting, Site), each with the area's icon: grey = nothing, a light blue tile = reads, a filled blue tile = writes, an amber dot on its corner = a granted row moves money.
- An area's level is its highest granted row. Beside the tiles one quiet line: "{n} permissions · {m} write"; nothing granted: "No permission yet".
- A tile's title and screen reader text: "Store: writes, moves money". Hover or focus on the tiles opens a short popover: an area a line with its level and "{n} of {m}"; no permission names.
- Under the list one legend line: the four states with their words.
- A sign-in application and a team device show what they may ask for at most, with the kind line saying they act as the person.
- Phone: a row is a card, name and state on top, the tiles and the summary under them.
- One pure function gives the seven levels and the two counts from the granted scopes; list, popover and the window's summary read it.

## AR2: how is a permission chosen?
- Head: search, "{n} of {m} chosen", three quiet chips: None, All read, All write. "All write" keeps its confirm that names how many rows move money.
- Column heads None / Read / Write over the rails. An area is one row: icon, name, one line of what it covers, then a rail: the reach scale with three stops. Moving it sets every row of the area to that level; a row that only reads stops at Read.
- A chevron opens the area's rows: name, one line, the "Moves money" pill where it applies, and its own rail (two stops for a row that only reads). The rails stand under the same column heads.
- An area whose rows differ shows a striped rail and "Custom · {n} of {m}"; moving it asks nothing and sets them all.
- Search opens the areas with a hit and hides the other rows; an area without a hit is hidden.
- Right column "What this application can do": an area a line in words, the rows that move money named; under 992 px it goes under the picker. A phone draws an area as a grid: name, then the rail under it.
- The rail is a radio group: arrow keys move it, the level is said in words. Posted names and the save are unchanged, so the starting points tick as before.

## AR3: where does an application open?
- In a window (the look's dialog, 980 px, a tall body scrolling by `ui/dialog-tall-content.md`), no drawer. Head: tile, name, kind line, state pill, close.
- Tabs as the segmented control: General, Permissions, Events, Connect, Logs; Devices and AI agent only where the application has them. The Overview tab's groups move to General unchanged.
- Foot: "{n} of {m} permissions" quiet on the left, Cancel quiet, Save filled; a locked application shows Close alone. Remove stays in General with its confirm.
- A changed tab left unsaved is said on the tab's label; closing with changes asks once.
- `openApp()` and every link that opened the drawer open the window on the same tab. Phone: a full sheet, the tabs scroll sideways.
- The pattern "Form window" joins the Design examples screen; "Form drawer" stays for the screens that keep one.
