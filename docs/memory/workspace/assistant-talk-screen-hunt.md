---
name: assistant-talk-screen-hunt
description: Bug hunt of what an assistant is told of the screen a talk line was asked on (includes/workspace/assistant_talk_screen.php, 2026-12-19): the faults fixed, what was read clean, the limits left
---

## What was read?
- `includes/workspace/assistant_talk_screen.php` whole; the place tag helpers in `assistant_talk_ask.php` (`ws_talk_place_for()`, `_parse()`, `_record()`); `pg_assistant_panel_view_line()`; how `pg_assistant_talk.js` `ask()` appends the list's line; `pg_ai_data_block()`.

## What was fixed?
- A list whose name or a filter value holds brackets ("Customer: Acme (UK)", a category "Shoes (men)") lost its whole line: the old pattern took only bracket-free text at the end, so the block told no filters, sort or rows shown, and the assistant answered about "this list" without them. Now `ws_talk_screen_line_text()` reads back from the closing bracket to its matching opening one.
- A record gone or out of the asker's reach was still told as `Record: <#kind:id> (Kind)`: the assistant named and could look for a record the person may not see now. Now no `Record:` line; the screen's name (the kind) alone, as memory always said.
- A record label or page name with a line break started a line of its own in the block that read as the block's (a forged `Record:` or `Filters:`). Every value is now one line.

## What was read clean?
- The tag is the server's (`ws_talk_place_for()` checks the record with the asker's rights; `ws_talk_place_parse()` refuses any other shape), so a crafted tag cannot name another table or a record the asker could not open when asking.
- Studio: the page is read with the asker's rights (`ws_talk_place_record()`); a page no longer theirs or deleted tells `Screen: Studio` alone. The data block escapes `<<<`.
- A list's parts are read by value shape, only after the screen's name, each "Label: Value"; values reach the block as data only.

## What is left?
- With the about line closed the tag still names the list screen, and the server cannot tell the browser's line from a person's own words ending "(Orders · Status: Paid)": those are told as filters. Only the asker's own words reach their own assistant, so no record or right leaks; telling the two apart needs the line sent as its own field.

## Tests?
- `tests/workspace_assistant_talk_screen_hunt_test.php`.

Related: assistant-screen-block.md, assistant-screen-list-order.md
