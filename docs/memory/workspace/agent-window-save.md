---
name: agent-window-save
description: Site Settings › Assistants and agents, an agent changed in its drawer and saved by the settings window's Save: which are written, two people on one agent, a new one started
---

## Which agents does a save of the settings window write?
- The one whose own "Save" was pressed, and every other one something was changed in, also after its drawer was shut with its X. All go through `ws_agents_settings_check()` and `ws_agents_settings_write()`.
- One nobody touched is not written: a write can set its next wake and clear its door's error.
