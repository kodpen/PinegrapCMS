---
name: settings-late-fields-save-path
description: Which functions of the Site Settings window compare with the fields of a pane's first draw, so a drawer or a closed row read when it is opened needs them taught about late fields
---

## Why can a pane not simply read a drawer when it is opened?
- The server is ready: a save module takes a part only when its marker or its fields came, so an absent part is left as stored.
- The window's shared script (`backend.src.js`, `pgSettingsModal`) is not: it compares with what came with the first draw. A field that arrives later is not in it, on any category.

## Which places compare with the first draw?
- The paint keeps `arrived` (the pane's `html` and `modals`), `opened` (`serializeArray()` of the form) and `baseline` (`snapshot()`), once.
- `review()` lights Save where `snapshot()` differs from `baseline`: a late field makes the pane look changed as soon as anything is touched.
- `save()` reads the pane again and calls `pgSettingsKeepOthers(drawnFields(arrived), opened, fields, drawnFields(answer))`: a late field is in `now` and not in `opened`, so it counts as changed by the person and overwrites what another tab stored meanwhile.
- The pane read again after a save, with the drawer opened again: the drawer has to be fetched before it can be opened.
- `keepForLead()` (a lead to Connections, `sessionStorage`) and the return, which puts the kept values back: the fields must be there first.
- `refusedDrawer()` finds the drawer by the refused field: one not yet read has none.

## What does late reading have to do?
- Add the arrived part to `arrived`, `opened` and `baseline` when it lands, and to the pane read again at the save.
- Tests first: a late field untouched is not posted as a change; one changed elsewhere meanwhile is kept; a refused one opens its drawer.

These are readings of the code, not tried in a browser: try each before the change rests on it.

Related: docs/memory/ui/settings-assistants-list.md
