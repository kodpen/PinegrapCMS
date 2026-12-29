---
name: panel-js-errors-notices
description: Which browser messages are no panel script error (the two "ResizeObserver loop" sentences), where they are left out, and how many of a session's ten reports one repeating fault may take; #23201
module: js_errors
---

## Which browser message is not a script error?
- "ResizeObserver loop completed with undelivered notifications." and, in older browsers, "ResizeObserver loop limit exceeded": the browser put a resize off to the next frame, nothing is broken.
- Symptom (#23201): they filled Site Log › "Panel JavaScript Errors" and used up the ten reports of a session, so a real fault later in it was lost.
- These two sentences alone, whole: an error thrown inside an observer's own function names ResizeObserver too and is a real fault.

## Where is it left out?
- `send()` in `assets/js/backend.src.js` (`browserNotice`), before it is sent or counted.
- `pg_js_error_record()` (`pg_js_error_is_browser_notice()`), for a cached older script. `js_error_report.php` builds the record before it counts: what is not recorded (this notice, an extension's script, "Script error." with no file) is answered 204 and takes no place of the session's ten.
- `pg_js_error_read()` passes over notices recorded before, so Site Log and the problem report do not show them. The file keeps them until they are thirty days old or Clear is pressed; no migration step deletes them.

## Can one repeating fault use up the ten reports?
- No: the same fault takes three places at most. The page's own "seen" list starts anew on every page load, so before, a fault raised on each page took all ten and hid the next one.
- Browser: `sessionStorage` key `pg_js_error_same`, by kind, message and script without its query. Collector: `$_SESSION['software']['js_error_same']`, by signature, `pg_js_error_same_allows()`, 429 past it; its folded message also joins faults that differ by a number.
- So the Count in Site Log grows by three a session at most for one fault.

## Which other messages without a fault can come?
- Tried in Chromium: leaving a page with a request running reports nothing. A promise nobody caught does: `AbortError` of an aborted request, `NotAllowedError` of a refused clipboard, a video that cannot play. They stay recorded: the script should catch them, and each names something to mend.
- No other "error" event without a fault was found in Chromium; Firefox and Safari were not run.

Tests: `tests/js_errors_test.php` (the listener itself runs in Node).

Related: docs/memory/core/panel-js-errors.md
