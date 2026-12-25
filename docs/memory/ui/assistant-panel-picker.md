---
name: assistant-panel-picker
description: The writing box's assistant picker of the Assistant column: the listbox, its keys, "Last line", how the chosen assistant is kept
module: assistant_panel
---

## How does the picker work?
- With two assistants the writing box's picture and name is a button (`aria-haspopup="listbox"`) that opens a `listbox` upward: picture, name, "Last line 15:06" (`pg_assistant_panel_lasts()`, one query, only on `_open`), a check on the chosen; arrows, Home, End, Enter, Escape (taken there, so the column stays). One assistant: no caret.
- Choosing another calls `assistant_panel_state` with `assistant`, kept in `$_SESSION['pg_assistant_panel_assistant']` (`pg_assistant_panel_choose()`), and reads that talk; `_open` without an assistant opens the kept one (`pg_assistant_panel_chosen()`).

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/ui/assistant-panel.md
