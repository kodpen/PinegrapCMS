---
name: assistant-panel-cards-all-count
description: What "Apply all" under an Assistant answer counts as applied: read from each change's card after the press, never "0 applied.", and the cards it keeps (#17367)
module: assistant_panel
---

## What does "Apply all" count as applied?
- Only a change whose card says applied after the press (dismissed for "Dismiss all"): `ws_talk_bulk_outcome()` (`includes/workspace/assistant_talk_cards.php`, pure) reads the cards `ws_talk_decide_all()` sends back, not the Workspace action's answer.
- A change the action answered success for but which still waits was not written: counted as failed, and its card carries "It could not be applied." ("It could not be dismissed.") as `trouble`.
- A refused change still waiting carries the refusal's own sentence. A failed or stale card keeps its own line and gets no second sentence.

## Why?
- #17367: a tester pressed "Apply all (2)" under two page title changes and the pages kept their names. The sentence counted the action's answers, so it could say success for a change that was not written. On a sandbox the same two page changes are written and both cards show "Applied"; the dev site's cause was not seen.

## What does the sentence say?
- `ws_talk_bulk_sentence($decision, $done, $failed, $taken)`: "2 applied.", "1 applied, 1 could not be applied.", "2 could not be applied." when none was; "Nothing was waiting to be applied." ("…dismissed.") when no card was left to take. Never "0 applied.".

## Which cards come back?
- The answer's changes, design proposals, drafted posts (`ws_talk_answer_post_cards()`, the work file's posts) and proposed tasks, as `ws_talk_extras()` draws them. Before, the posts' cards left the list after "Apply all" until the talk was opened again.

## What is left?
- `ws_change_write_page()` (`includes/workspace/changes.php`) does not check its `UPDATE page` result, so a failed write is still marked applied.

## Test?
- `tests/assistant_panel_cards_test.php`, `test_assistant_cards_apply_all_pages`.

Related: docs/memory/ui/assistant-panel-cards-all.md
