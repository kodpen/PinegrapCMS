---
name: assistant-screen-last-look
description: The line "Claude looked at this screen, 14:32" under "Watching this screen" in the Assistant column: which look it names, who sees it, on which screen, when it goes, how it is spoken once
module: assistant_panel
---

## What does the line say?
- `{name} looked at this screen, {time}`, under "Watching this screen": the last look of `workspace.screen.get` that read something. One line: no list, bell, sound or setting. Before, a person whose connection only looked saw nothing but "Watching this screen".
- The name is the connection's own (`api_devices.name`, read anew each time), cut by the line's width with the whole in the title; the time is the person's zone and clock (`get_absolute_time()`), with the bell's day before it once it is not today.

## Which look counts?
- One the caller got: `ws_ai_outside_look()` keeps the mark as it hands the text out. Off, shut, away and late keep none. A closed screen whose text came without fields was a look.

Related: assistant-screen-mcp.md, assistant-screen-view-switch.md, ui/panel-background-polls.md
