---
name: settings-assistants-permission-window
description: Site Settings › Assistants and agents, the window "<name>'s permissions": areas on tracks of four stops, what each stop writes, who may move it, the switch, what a save leaves alone
---

## What is the window?
- "Edit" on a line of the row "Permissions", and "Permissions" in Pinegrap AI's drawer: the areas of Application Access with their permissions (an area whose module is off is left out, while the row Permissions always draws seven tiles), each on a track (an area given in part reads "Custom · 4 of 6") with the stops Off, Reads, Proposes and Without asking; None, All read, All propose; what it may do in three lines; where it may be asked.
- It took the place of the row "Changes without asking" (#23708). The old address `#pgset-ws-standing` opens the row Permissions.
- Its body is read when it is first opened (`permission-<key>`, `ui/settings-late-fields-save-path.md`), so it adds no query and no body to the pane's first request.

## What does a stop write?
- Off: no scope of the permission. Reads: its read scope. Proposes: its write scope. Without asking: the write scope and the site's standing permission of that kind (`workspace/assistant-standing-leave.md`).
- Any other stop takes this assistant's standing permission back; None does so for each kind.
- "Proposes" keeps the write scope, so another assistant on the same application keeps its own. "Reads" and "Off" take the scope away, and with it the site's standing permission of every assistant on that application (`ws_standing_site_follow()`).
- Whichever Save of the pane comes next writes them, also after the window was shut with its X (`ws_permission_window_sent()`); Cancel puts them back.
- Only moved permissions are written: a scope the picker does not offer now (a module that is off) stays as stored, and an untouched save writes nothing.

## Why is the fourth stop sometimes a lock?
- Only `product` and `offer` have a kind of standing permission; every other permission, and an area's own track, has a lock with its reason. A new kind in `ws_change_standing_kinds()` gets its stop by itself when its permission is called `<kind>s`.
- It is a lock too where the person may not make that change themself, or the assistant is not switched on, which the lock then says.

## Who may save?
- The checks of Application Access's Permissions tab (`ws_permission_window_may()`): roles 0, 1 and 2, and not an application of an account above theirs (`api_app_row_locked()`). Others look at it, with no Save.
- As on that tab, nobody is asked whether they hold the permission themself; the fourth stop does ask it.
- The save is refused whole when a stop is not on offer, or another application was chosen meanwhile (`ws_permission_window_check()`).

## What of "Works only on what it is asked"?
- One switch under the name it has in Application Access, administrators only. An application's agent: both ways. Claude: on only; its drawer has no switch of its own, just a line and a button to this window (`workspace/claude-key-reach.md`). Pinegrap AI and models: always on.

Tests: `tests/settings_assistants_permission_window_test.php`.

Related: docs/memory/ui/settings-assistants-permissions.md, docs/memory/workspace/agent-asked-only.md
