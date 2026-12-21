---
name: assistant-screen-view-switch
description: "Watch my screen" kept from screen to screen: the session key, the assistant_panel_state action, the eye taking the action's answer, #17285 not reproduced
module: assistant_panel
---

## Where is the switch kept?
- `$_SESSION['pg_assistant_panel_watch']`, for the session, as the chosen assistant is. Off until the person presses the eye; off again with the eye, the pill's "Stop" or signing out.
- Written by `api.php assistant_panel_state` through `pg_assistant_panel_state_keep()` (`includes/fn/assistant_panel.php`), which calls `ws_talk_screen_view_keep_switch()` only when the request carries `watch`. A request without it (column opened or shut, an assistant chosen) leaves the switch as it is.
- The action keeps the session open for writing (`pg_panel_assistant_gate(true)`); the talk's other actions close it early and never write it.

## Who reads it?
- The column's head: `pg_assistant_panel_watching()` prints the eye pressed and `pg_assistant_panel.js` draws the pill. Not the Workspace module's reader: the dashboard prints the column without that module loaded, and the button then read off after every reload (#17263).
- The talk's send: `ws_talk_screen_view_on()` (`assistant-screen-view.md`), the same key.

## What does the eye do with the action's answer?
- `watch(on)` draws the switch at once, then takes `data.watch` from the answer: a keep that failed or was refused turns the eye and pill back off on this screen, instead of the next screen showing it off. A later press's answer wins over an earlier one's.
- Every open tab follows the kept answer (`BroadcastChannel` "pg_assistant_watch"): "Stop" in one tab ends the reading and the tab sharing in all.

## Was "forgotten on the next page" (#17285) reproduced?
- No. On a sandbox with one and with six PHP workers: list screens and the dashboard, leaving right after the press, closing and reopening the column, Stop. The eye and pill came back on every next screen and the next line carried that screen's text (`watch_chars`).
- Pinned by `test_assistant_screen_view_switch_kept_across_requests` (`tests/assistant_screen_view_test.php`).

Related: assistant-screen-watch-hunt.md, assistant-screen-view.md, ui/assistant-panel.md
