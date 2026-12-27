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
