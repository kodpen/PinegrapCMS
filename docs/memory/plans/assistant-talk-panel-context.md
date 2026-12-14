---
name: assistant-talk-panel-context
description: Plan assistant-talk, step AT5 in detail: the panel Assistant's Context row, the ring's popover, the five commands typed with a slash and their answers, New conversation's mark row
priority: 6
---

## The Context row and the ring
- Sheet 1, boards C (the row), F, E and H. Both are the Studio's (`designer/designer-assistant-context.md`), fed by `ws_talk_context()` (AT3).
- The row, under the head: "Context", a 4 px bar, the percentage, a chevron; amber from 80 %. Opened: Conversation, This screen and Tools with their figures, "Older turns were shortened" when they were, and the text buttons "Compress" and "New conversation".
- The ring, 20 px, in the writing box before Send. Its popover: Today, This month and Context, each a bar, when it starts again and a percentage; under them "Compress" and "New conversation". With Claude chosen it holds Context alone. Red when Today or This month is used up.
- The head's "More" menu: "New conversation", "Compress", "Context" (opens the row).

## The commands
- A line that starts with `/` opens a list above the box (board E), filtered as the person types; arrows move, Enter chooses, Escape closes. A command is never sent to the assistant and never kept as a line.
- `/compact` "Compress the talk"; `/clear` "New conversation"; `/autocompact 300000` "Compress by itself at this size" (`off` takes it back, alone it says the value); `/context` "What fills the context"; `/usage` "Today's and this month's use".
- The answer is a quiet line in the talk, gone on the next load: "Compressed: 12 turns were shortened.", "Compresses by itself at 300,000 tokens.", "The most allowed here is 150,000 tokens; set to that." `/context` and `/usage` draw the row's and the popover's figures as a small card.
- Another word after `/` sends nothing: "No such command." under the box.

## New conversation
- Board H. A mark row "New conversation · day and time"; the lines before it fold under one row "Previous conversation · 42 lines" that opens them. No dialog; nothing is deleted (`workflow/decisions-made-product-233.md`).
- The Context row reads 0 % until the next line. A request still running is cancelled with the kept version's sentence, shown as its quiet line.

## What must not be skipped?
- Every figure of the row, the ring and `/usage` comes from one answer; none is counted in the browser.
- Keyboard: the command list is a `listbox` with `aria-activedescendant`; the popover closes on Escape and gives the focus back.
- `tests/assistant_panel_context_test.php`: each command parsed (pure); a command never stored; the limit cut to the ceiling.
- `ui/assistant-panel-context.md` is written.

## Screen check?
- Light and dark at 1440 and 390 px: the row shut, opened and amber; the popover with Pinegrap AI and with Claude; the command list; each command's answer; the mark row with the folded row.
