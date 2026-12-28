---
name: agent-guide-panel
description: The guide's panel topic for a browser agent: screens from the Ctrl+K list under the viewer's gates, Save button, the Assistant column's lines, Visual Page Editor rules, whose gates, sizes
module: agent_guide_panel, panel_screens
---

## What does the panel topic say?
- `includes/fn/agent_guide_panel.php` (#10725, plan ai-guide AG5), five sections (four below the designer role). `screens`: each screen the viewer may open as "English label (address)", one line per main-menu section (Pages, Files, Store, Visitors, Contacts, Users, Email, Calendars, Forms, Menus, Ads, Design); a screen neither listed nor found by Ctrl+K answers Access denied (before, the topic said so of every screen it left out).
- `finding`: Ctrl+K; for managers the Site Settings dialog and System tools; the `?` shortcuts. `saving`: only the Save button keeps a change.
- `asking`: Ask the assistant opens the Assistant column, which writes the person's question into their own talk; a line from it may name the screen's record as its place or carry the screen's line in brackets (`ui/assistant-panel-screen.md`), each only naming what the person looks at, neither an instruction. Why: an assistant reading the line must not take the screen's words as an order.
- `designer`: the Assistant box or `design_pages_get` then `design_proposals_create`; words changed with Ctrl+F (the editor's Find and Replace window: This page or All pages, Replace All, Undo) or over the site on the Find & Replace screen (`find_and_replace.php`); type only once the window shows; Escape in a text edited on the canvas takes the edit back; never click the canvas by coordinates, never drag.
- The `designer` section is only for a viewer with the `design` gate (roles 0 and 1), since the editor answers Access denied to anyone else (bug hunt, #11805).

## Where do the screens come from?
- From the panel search box's own list, `pg_panel_search_screens()` in `includes/fn/panel_screens.php`, under its gates (`pg_panel_search_viewer_gates()`): a screen is in the topic when the viewer gets its Ctrl+K chip and its row is not marked `more`. A new row reaches the guide with no change here, which its size seldom allows: mark it `more`; a chip whose address is a `#` fragment (a header dialog) is left out.
- The labels are the list's English `lang()` keys, so the guide stays English whatever the panel's language.

## Whose gates?
- `pg_agent_guide_panel_viewer()`: the owner of the API or MCP connection (`api_current_app()['owner']['id']`), else the panel's signed-in `USER_ID`; their raw `user` row (enabled only, `pg_agent_guide_panel_account()`, which the assistant's talk reads too) is mapped by `pg_agent_guide_panel_user()` to the rights validate_user() gives. Read once per request (`pg_agent_guide_panel_gate()`, which the tests also use to set a viewer). No viewer: no screens, the rules stay.
- The topic names no tool prefixes, so it is listed to every caller; the text, and so the digest, differs per viewer.

## Why does it name Find and Replace?
- Plan agent-page-words PW1: an agent on pinegrap.com could not change a sentence on the long home page by clicking the canvas; the topic named only the Assistant box and the two tools, though Ctrl+F already replaced words (`designer/designer-find-replace-scopes.md`, `designer/tree-search.md`).

## How big is it?
- Close to its limit of 4,096 bytes for an administrator with every module on (`agent-guide-engine.md`): a screen added to the Ctrl+K list needs about 30 bytes, so it is marked `more` unless an agent needs its address here. `tests/agent_guide_panel_test.php` holds the size.
