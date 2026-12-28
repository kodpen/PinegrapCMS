---
name: assistant-column-other-tab
description: A question asked in the Assistant column of one browser tab shows in the others: when a tab reads its talk once (entered again, column opened again, told of a sent line) and when it asks nothing
module: assistant_panel
---

## When does a tab read what another tab wrote into the talk? (#22269)
- Once as it is entered after it was out of sight (`seenAgain()`, `assets/js/pg_assistant_talk.js`), also one that was loaded out of sight.
- Once as a column that was shut is opened again (`resume()`).
- Once as another tab of the browser says it sent a line, while this one is in sight.
- That reading is `refresh()`, `assistant_talk_sync` with `after_id`; it goes on only while the answer says a request runs, so the question, the work list, Stop and the hint under the box come together.

## When does it ask nothing?
- An idle talk in a tab that stays in sight: no poll, and the window's `focus` alone sends nothing.
- A tab out of sight or a shut column that is told of a line: it reads when it is shown.

## How do the tabs tell each other of a line?
- BroadcastChannel `pg_assistant_talk`, `{wrote: <assistant key>, page: PAGE}`, once the server took the line. A tab passes over its own page's number; a line sent by "Go on" goes with an empty one, so another talk on the same page reads too.
- `designer_ai.js` listens on the same channel and looks at `began` alone.

## What was wrong before?
- A tab entered again read only when a card stood open or its last reading had failed, a column opened again the same, and a sent line was told to nobody. A question asked in one tab never showed in the other, not even its answer.

## How many requests? (measured in a browser with two tabs)
| Case | Before | Now |
|---|---|---|
| Idle talk in sight, 7 s | 0 | 0 |
| Tab entered again, no request running | 0 | 1 |
| Column opened again | `assistant_panel_state` | the same and 1 |
| A sentence asked: the tab that asks | 5 readings in a 10 s job | 5 |
| A sentence asked: another tab in sight | 0 | 5, one every 3 s while the job runs |
- The words being typed, the caret, a selection and a talk scrolled up stay as they are.

## Test?
- `tests/assistant_column_place_test.php`. PR #22272.

Related: assistant-column-place-kept.md, workspace/assistant-job-goes-on.md
