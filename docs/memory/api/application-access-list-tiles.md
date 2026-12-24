---
name: application-access-list-tiles
description: Application Access list: seven area tiles per application (None, Reads, Writes, the Moves money dot), the "{n} permissions" line, the details popover, the legend, phone cards
---

## What does a row of the Application Access list show of the permissions?
- Seven small tiles, one per area in the order of `api_app_permission_areas()` (Store, Storefront, Content, Design, Workspace, Accounting, Site), instead of a pill per permission name.
- A tile has the level of the area's highest granted row: grey for nothing, light blue for reads, filled blue for writes. An amber dot on its corner says that a granted row of the area moves money.
- Beside them "{n} permissions · {m} write", or "No permission yet". The legend under the list says the four states in words; colour is never the only sign.
