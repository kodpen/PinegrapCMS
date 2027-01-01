---
name: assistant-panel-picker
description: The writing box's assistant picker of the Assistant column: the listbox, its keys, "Last line", how the chosen assistant is kept
module: assistant_panel
---

## How does the picker work?
- The dashboard's Assistant card draws it too, with a line of its own under each name and rows that cannot be chosen (`dashboard-v2-ai-card-box.md`).
- With two assistants or more the writing box's picture and name is a button (`aria-haspopup="listbox"`) that opens a `listbox` upward: picture, name, "Last line 15:06" (`pg_assistant_panel_lasts()`, two queries, only on `_open`), a check on the chosen; arrows, Home, End, Enter, Escape (taken there, so the column stays). One assistant: no caret.
- Choosing another calls `assistant_panel_state` with `assistant`, kept in `$_SESSION['pg_assistant_panel_assistant']` (`pg_assistant_panel_choose()`), and reads that talk; `_open` without an assistant opens the kept one (`pg_assistant_panel_chosen()`).
- A long name ends in dots in the box; a long list scrolls (24rem at most) and keeps the chosen row in sight (#21236). Before, a 100-character name ran out of the box and pressed the round Send.

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/ui/assistant-panel.md
