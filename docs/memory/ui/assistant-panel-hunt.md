---
name: assistant-panel-hunt
description: Bug hunt of the panel's Assistant column (2026-12-18): phone width keeps Tab in the column, the about line wraps whole, a new answer is announced as words; what read clean
module: assistant_panel
---

## What was fixed?
- Below 768 px the column covers the screen, but Tab walked from Send into the hidden list behind it (Add order, filters, selects). Now `shield()` in `assets/js/pg_assistant_panel.js` makes `.software-navbar`, `.software-sidebar` and `.software-content` inert while the column is open at that width, and gives back only what it marked (`data-pg-assistant-inert`). Dialogs, drawers and menus are their siblings, so they still take the keys.
- The about line ended in an ellipsis, so a list's line ("Orders · Period: … · Status: …") was cut where it names the filters that go with the next line, and a phone had no hover to read it. `.pg-assistant-about-name` now wraps (`backend_assistant_context.src.css`, joined after `backend.src.css`), with the line as its `title`; past three lines it folds with More (`assistant-panel-about-strip.md`).
- A list's line goes after the words as " (line)" and the server refuses a body over `WS_MESSAGE_MAX`. The field's `maxLength` now leaves it room while the about line is on (`drawAbout()`), and takes it back when the line is closed.
- The live region said a new answer as its markup with the tags cut out, so "&amp;" and "&#039;" were read aloud. It now reads `plainText()` of the answer.
- Tests: `test_assistant_panel_phone_keeps_the_focus`, `_about_line_shown_whole`, `_answer_said_as_text` in `tests/assistant_panel_test.php`.

## What read clean?
- Every `api.php` action of the column checks the session, then `validate_token()`, then the Workspace gate. `ws_talk_find()` goes through `ws_talk_can_read()`, so a person whose "May use assistants" is off cannot read, decide cards or stop requests.
- Cards are decided through the Workspace's own actions, with the person's rights. The place a line names is checked again on the server (`ws_talk_place_for()`).
- Talk text is the server's escaped markup; names, labels and figures are set as text. Every `words.*` key the scripts read is sent by `pg_assistant_panel_words()` or `pg_assistant_panel_context_words()`.
- The open state is kept between screens (session plus the stamp file). It was checked on the sandbox at 1440, 1000 and 390 px, light and dark. Escape is taken first by the command list, the popover, the edit box, the reply row and the picker. The column's CSS uses only `--pg-*` tokens.
- The panel is never right-to-left (its languages are English and Turkish), so the column's physical `right`/`border-left` are not a fault.

## What was left?
- Each `mount()` adds its own `window` listeners (menu keys, mousedown, resize, scroll) and never takes them off. A pick of the other assistant or a fresh open mounts again. The old ones find no menu and do nothing, so nothing shows.
