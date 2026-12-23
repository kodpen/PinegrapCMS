---
name: designer-save-lost-answer
description: Page Design Studio: a Save or Publish whose answer was lost ("Network error") after the server stored it; the next press asks for that answer (send_key, sent_before) and saves only what changed since
---

## What happens when a save's answer is lost?
- The next Save or Publish first asks the server whether that save was stored. If it was, the editor takes the ids of the design and its pages from the first answer and saves only what was changed since; a new design then moves to its edit address. If it was not, the save runs as it is now.
- Before: a new design said "The name that you entered is already in use", so did a second page added to a stored design, and a stored page's own lost save came back as "was changed by somebody else after you opened it" (#18267).
- Another design of the same name is refused as before: only the same person's `send_key` finds the first answer.

## What does the browser do?
- `_saveAjaxImpl()` in `assets/js/style_designer.src.js` sends a `send_key` with every save. No answer, or a gateway's 502 or 504, keeps `_sdSaveLost`: the key and the save's own `take()` (ids and baselines) and `tell()` (messages, redirect).
- `_sdSaveLostAsk()` sends only the key and `sent_before=1`, never the pages: replaying the old content could publish what was meanwhile made a draft.
- `_sdSaveFound()` turns the form to the edit address; `_sdSaveMove` keeps the first save's messages, page ids and address until the later save is answered. The Publish window is told of pages by the tab keys it knows (`_sdSaveOptsRenamed()`).
- A page changed since keeps its own draft state and times over the answer's (`_pgKeepUnsaved()`).

## What does the server do?
- `pg_designer_screen_post_once()` in `includes/designer_screen.php`, for `add_system_style.php` and `edit_system_style.php`, runs the save through `pg_panel_sent_once()` as `design_save`; `pg_designer_screen_post()` gives its reply back (`return_reply`) so that it is kept before it is sent. A question for a key not on file answers `not_stored` and writes nothing.

## What is not covered?
- The answer is kept as long as any panel write's (`panel-write-sent-again.md`); after that, or after a reload of the editor, the design is found in the designs list.
- A template's page that the first save had to rename, changed again between the two saves: the later save is refused for the name, and the page is renamed by hand.
- What is typed while a new design's first save runs and is answered is not saved: the editor moves to the edit address 400 ms later.

Tests: `tests/designer_save_lost_answer_test.php`.

Related: docs/memory/workspace/panel-write-sent-again.md, docs/memory/ui/panel-slow-connection-hunt.md
