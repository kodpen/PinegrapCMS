---
name: panel-js-errors-notices
description: Which browser messages are no panel script error (the two "ResizeObserver loop" sentences), where they are left out, and how many of a session's ten reports one repeating fault may take; #23201
module: js_errors
---

## Which browser message is not a script error?
- "ResizeObserver loop completed with undelivered notifications." and, in older browsers, "ResizeObserver loop limit exceeded": the browser put a resize off to the next frame, nothing is broken.
- Symptom (#23201): they filled Site Log › "Panel JavaScript Errors" and used up the ten reports of a session, so a real fault later in it was lost.
- These two sentences alone, whole: an error thrown inside an observer's own function names ResizeObserver too and is a real fault.

Related: docs/memory/core/panel-js-errors.md
