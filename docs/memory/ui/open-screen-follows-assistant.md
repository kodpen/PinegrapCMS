---
name: open-screen-follows-assistant
description: An open panel list or edit screen shows what an assistant just changed: the event of kind and id, rows drawn again in place, a form's fields filled or a "Reload" line, how a screen joins
module: assistant_panel, list_table
---

## What is the rule?
- Owner (2026-12-26): an open screen shows what the assistant just changed. Before, the Products list and Edit Product went on showing the old price until the page was reloaded.
- A list draws the record's row again in place; an edit screen with nothing typed takes the new values; with something typed nothing is overwritten and a line above the form says "This record has changed." with "Reload".
