---
name: site-keeper-checks-unread-kept
description: What the Site keeper may write down for a later run when a pattern could not read the line, a customer's name or the duty's text to its end: the line is not kept, and is never taken as empty
---

## What happens to a line for a later run that could not be read to its end?
The rule stands in `site-keeper-before.md` (`ws_keeper_reading()`): not read is not clean, and never an empty text.
- `ws_keeper_line_refusal()` (`site_keeper_written.php`) refuses it: a line of the notebook, a wake's note, a case handed over, a reason for another rhythm, a lesson.

Tests: `tests/site_keeper_reading_kept_test.php`, `tests/site_keeper_reading_test.php`.
Related: docs/memory/workspace/site-keeper-before.md, docs/memory/workspace/site-keeper-checks-unread.md
