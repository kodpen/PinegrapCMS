---
name: assistant-panel-context
description: The panel Assistant's Context row, the ring's popover, the More menu, the commands typed with / (assistant_talk_command) and New conversation's mark row with "Previous conversation" folded above it
module: assistant_panel_context
---

## What does the Context row show?
- Under the head: "Context", a 4 px bar, the percentage, a chevron; amber from 80 %. Opened: Conversation ("812 / 32,768 tokens", of the size at which it is shortened), This screen, Tools and Instructions in tokens, "Read from the cache", "Older turns were shortened" when the talk told turns as lines, and "Compress" and "New conversation" as text buttons.
- The percentage is what the next step sends of what the assistant can read: `ws_talk_context()` through `pg_assistant_panel_context()` (`includes/fn/assistant_panel_context.php`). This screen: the about line's record label or list source. No talk yet: the empty figure.
- After New conversation it reads 0 % until the next line (`pg_assistant_panel_context_view()`), tools included.

## Where does each figure come from?
- One answer, never counted in the browser: `context` of `assistant_talk_open`, of `_sync` once no request runs, and of `assistant_talk_command`.
- With Pinegrap AI the context carries `usage` (Today, This month): `pg_design_ai_usage()`, loaded for the panel from `includes/designer_ai_context.php` and `includes/fn/ai_quota.php` (`pg_assistant_panel_usage_load()`). Claude: `usage` is null.

## What is the ring?
- 20 px, in the writing box before Send (`pg_assistant_context.js`). The fullest of Context, Today and This month, named in its title and the popover's first line; Context alone with Claude (`workspace/assistant-context-figure.md`).
- Popover (`role="dialog"`): Today, This month, Context and Conversation (against its own limit), each a bar, a line under it and a figure, the month's foot line, "Compress", "New conversation". Escape or a click outside closes it.
- The head's More menu (the look's `.menu`): New conversation, Compress, Context (opens the row).

## Which commands are there?
- `/compact` "Compress the talk", `/clear` "New conversation", `/autocompact 300000` "Compress by itself at this size" (`off` takes it back, alone it says the value), `/context` "What fills the context", `/usage` "Today's and this month's use".
- A line `^/word( rest)?$` is a command (`pg_assistant_panel_command()`, mirrored by `pgAssistantContext.parse()`); "/products/12 …" is not. Another word: "No such command." under the box, nothing sent.
- The list opens above the box while the line is "/" and a word: `listbox`, the field's `aria-activedescendant`, arrows move, Enter or Tab chooses, Escape closes. `/autocompact` is written into the field to be finished; the others run at once.
- `assistant_talk_command` runs one through `ws_talk_action()` (`ws_talk_compress`, `ws_talk_new`, `ws_talk_limit`); with no talk yet a write answers "Nothing was asked of this assistant yet.". `_send` and `_attach` refuse a line that parses as a command: a command is never kept as a line or sent to the assistant.
- Its answer (the server's text, e.g. "Compressed: 12 turns were shortened.") is a quiet line after the line it followed, gone on the next load. `/context` and `/usage` draw the row's and the popover's figures as a small card.

## How does New conversation look?
- From More, the row, the popover or `/clear`; no dialog, nothing deleted (`workflow/decisions-made-product-233.md`). `ws_channel_clear()` writes the system line "New conversation" and stops open requests; the column reads the talk again.
- That line is drawn as the mark row "New conversation · Today 15:20"; above it one row "Previous conversation · 42 lines" (`ws_talk_previous()`: lines before the floor, refusals counted, earlier marks not) opens them in place, read with `assistant_talk_open` `past` (`ws_talk_past_page()`, 30 a page, "Show earlier").

## Where are the tests?
- `tests/assistant_panel_context_test.php`, `tests/assistant_context_figure_test.php`.

Related: docs/memory/ui/assistant-panel.md, docs/memory/ui/assistant-panel-talk.md, docs/memory/designer/designer-assistant-context.md
