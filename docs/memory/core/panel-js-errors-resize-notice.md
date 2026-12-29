---
name: panel-js-errors-resize-notice
description: Why the browser's "ResizeObserver loop" notice is no panel JavaScript error: how it is told from an error a script throws with the same text, where it is left out, what may join it
module: js_errors
---

## Why is the "ResizeObserver loop" notice not recorded?
- The browser says with it that a resize was put off to the next frame; nothing failed and nothing is missing on the screen.
- Symptom (#23201): the Workspace raised it so often that it used up the ten reports of a browser session; a real script error after it was not recorded, and the Site Log card and the problem report were filled with it.

## How is it told from a real error?
- Kind `error`, line 0, and the whole message is "ResizeObserver loop completed with undelivered notifications." or the older "ResizeObserver loop limit exceeded".
- What a script throws with that text is recorded: Chromium 159 puts "Uncaught " before it and gives a line; the notice came with line 0, column 0 and `event.error` null (tried 2026-12-29).

## Where is it left out?
- The listener in `assets/js/backend.src.js`, before it counts: the notice takes none of the session's ten reports.
- `pg_js_error_notice()` in `pg_js_error_record()` (`includes/fn/js_errors.php`), on the message as it was sent (the fold drops "Uncaught "): a page opened before an update still runs the old listener. Such a report still counts towards the ten.
- Entries recorded earlier stay until they are 30 days old or the card's Clear button is pressed.

## May another notice be added?
- Only when it is shown that a browser raises it with nothing broken. A refused promise (a stopped `fetch`, a blocked `play()`) is not such a notice: a script left it unhandled.
- Test: `tests/js_errors_resize_notice_test.php`.

Related: docs/memory/core/panel-js-errors.md
