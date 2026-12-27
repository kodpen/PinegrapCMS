---
name: tag-reader-missing-rights
description: A tag resolved for a reader with a short list of rights (bell, mention, push): what is missing counts as "no" (ws_viewer_filled()); PHP warning Undefined array key "forms"
---

## What happens when a tag's reader comes without a right's key?
- `ws_refs_resolve()` (`includes/workspace/refs.php`) passes its reader through `ws_viewer_filled()` (`access.php`) first: a right that is not named is one the reader does not have, a missing role is a User's, a missing id nobody's. The tag is then drawn as a locked one ("Form"), with no name and no link.
- Why there and not at the callers: `ws_rights_for_id()` gives only the Workspace's own rights (member, board, ...), and the bell's writers each added three of the seven module keys by hand. The calls that made a short reader: `ws_bell_add()`, `ws_bell_renew()`, `ws_bell_viewer()` for an account that is gone, `ws_task_taken_keep()`.
- Symptom fixed (#21852): each message that mentioned a person and tagged a form submission wrote `Undefined array key "forms"` to the PHP log. `calendars`, `users` and `erp_cash` were missing in the same way for an event, a user and a cash receipt. The bell's sentence did not change.

## What does a caller do now?
- Hands over the rights it has; it adds no `false` keys. A reader who should see names is made with `ws_viewer()`.
- A new right a tag asks for goes into `ws_viewer_rights()` (`frame.php`) and `ws_viewer_filled()`; the test compares the two.
- `ws_ref_types()` (the kinds offered for a tag) does not fill: it is asked only with a whole reader.

Tests: `tests/workspace_tag_short_reader_test.php`.

Related: docs/memory/workspace/bell-lines-read-together.md, docs/memory/workspace/let-people-know-record-tags.md
