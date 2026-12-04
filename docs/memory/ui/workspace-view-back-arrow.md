---
name: workspace-view-back-arrow
description: The back arrow of a view inside a Workspace page (viewBack(), #ws-view-back): in the breadcrumb strip when wide, on the name line below 768px; its callers
---

## How does the arrow step back inside a Workspace view?
- Workspace screens print no arrow. `viewBack(label, onBack, refocusKey)` (`workspace.js`, kit `PGWsKit.viewBack`) draws `button#ws-view-back.pg-backbtn` at the head of `.pg-breadcrumb` (made before `main#content` if missing) while a view is open; `viewBack(null)` removes it.
- Below 768px, when the page has `h1.pg-phone-name`, the same button stands on the name line before the name instead (a `div.pg-phone-head` made around the h1, as a panel screen's arrow; #13284). It moves between the two places when the width crosses 768px (`VIEW_BACK_PHONE`), keeping focus.
- Used by `workspace_flow.js`: a flow and the gallery (to the flow list), the gallery opened from a flow (to that flow), a scheduled action (to the list) (#3971). Kept: OneNote back inside the modal Import dialog, and the phone-only notes list switch.

## What keeps it?
- `tests/workspace_view_back_test.php` (the callers) and `tests/panel_header_phone_test.php` (the phone row).

Related: docs/memory/ui/back-arrow-targets.md, docs/memory/ui/panel-phone-screen-name.md
