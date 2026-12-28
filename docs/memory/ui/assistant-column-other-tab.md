---
name: assistant-column-other-tab
description: The Assistant column between browser tabs: when a tab reads its talk once, when it asks nothing, and how the reactions under a line already drawn follow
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

## How do the reactions under a line already drawn follow?
- `assistant_talk_open` and `assistant_talk_sync` say the `moment` they read at (the server's clock, taken before anything is read); the next `assistant_talk_sync` sends it as `since`, and `reacted` answers the lines up to `after_id` whose reactions may have changed since: `{id, reactions}`, an empty list where the last one went (`ws_talk_reacted()`, `assistant_talk_view.php`, over `ws_messages_touched()`).
- So the 👀 of a question and the ✅ of its answer come with the reading that brings them: no request more (three readings of a 6 s job before and now), one indexed query more. A failed request loses its 👀; a stopped one keeps it, as the server does.
- `takeReactions()` changes the lines it knows and adds none. While a press of the person's is on its way, or came after the reading was sent, it takes nothing and the moment stays: the next reading brings it, or one `refresh(true)` where none is due.
- The whole channel view has its own reading for this (`ws_sync`, `since_ts` and `changed`).

## What was wrong before?
- A reading took only the lines after the newest one, so a question kept its 👀, or showed none, until the talk was loaded again.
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
- `tests/assistant_column_place_test.php` (PR #22272), `tests/assistant_reactions_follow_test.php` (PR #22380).

Related: assistant-column-place-kept.md, workspace/assistant-job-goes-on.md
