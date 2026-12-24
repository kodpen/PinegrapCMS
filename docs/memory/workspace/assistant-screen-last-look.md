---
name: assistant-screen-last-look
description: The line "Claude looked at this screen, 14:32" under "Watching this screen" in the Assistant column: which look it names, who sees it, on which screen, when it goes, how it is spoken once
module: assistant_panel
---

## What does the line say?
- `{name} looked at this screen, {time}`, under "Watching this screen": the last look of `workspace.screen.get` that read something. One line: no list, bell, sound or setting (#19810). Before, a person whose connection only looked saw nothing but "Watching this screen".
- The name is the connection's own (`api_devices.name`, read anew each time). `ws_ai_outside_looked_line()` gives the sentence in three parts, so the line's width cuts the name and never the time; the whole is in the title.
- The time is the person's zone and the site's clock (`get_absolute_time()`), with the bell's day before it ("Yesterday 23:50") once it is not today.

## Which look counts?
- One the caller got: `ws_ai_outside_look()` keeps the mark as it hands the text out. Off, shut, away and late keep none. A closed screen whose text came without fields was a look.

## Who sees it, and where?
- The person whose screen it was, in the session it was looked at in, on that screen alone. The browser names the screen (`where`: the file and the record its toggle names, else the address's query); only a hash of it is kept. Another record of the same file is another screen; coming back shows the line again while it is still the last look.

## When does it go?
- With the switch (`ws_ai_outside_forget()`), the session, and the connection: `ws_ai_outside_connection()` asks at each look of the bell whether it still stands and holds `workspace:screen`, only once there is a line to draw.

## Where is it kept and how does it travel?
- `looked` in the person's `data/temp/assistant_outside_<user>`; no column, no request of its own: it comes with the bell's look, so up to 10 s after the look.
- That look is a panel request: only `scopes`, `devices` and `oauth/server.php` of the API open to it. Loading `auth.php` or `db.php` there ended it with an empty answer, the bell's count too (`core/api-panel-gate.md`).

## How is it drawn and spoken?
- Its place stands empty while the switch is on, so the talk does not move when it comes. `window.pgAssistantWatching()` draws both rows for the Design examples screen ("Assistant talk").
- The Context row is drawn again with each talk, so the visible line is no live region: a hidden `role="status"` in the column says each look once in a browser (`localStorage` `pg_assistant_looked`) and is emptied after 10 s.

## Tests?
- `tests/assistant_screen_outside_test.php` (`looked`).

Related: assistant-screen-mcp.md, assistant-screen-view-switch.md, ui/panel-background-polls.md
