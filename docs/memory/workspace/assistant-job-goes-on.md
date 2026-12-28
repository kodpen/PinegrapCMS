---
name: assistant-job-goes-on
description: A job that goes on by itself after "Apply all" or "For this job" under a leave: when, what stops it and the sentence it says, why two tabs start one round, "Go on" without a leave
module: assistant_panel
---

## When does a job go on by itself?
- The answer said more steps follow, "For this job" stands, every change of the job is decided and the answer's request is the talk's newest one. The press that decides the last card ("For this job", "Apply all", "Apply") starts the next step; so does an answer that arrives in an open talk with everything on it applied under the leave.
- The next step is the same line "Go on" sends, tied to the job, at most `WS_TALK_JOB_MOST` (20) a job.
- A talk that is only opened or reloaded starts nothing: "Go on" stands there to be pressed.

## What happens without a leave?
- "Go on" is offered under the answer. The person is never asked to write.

## What stops it?
- A card that still waits: what cannot be undone is asked every time.
- A card that failed, that the record moved under, or that was dismissed: a quiet sentence above "Go on" says why the job did not go on.
- "Take it back", and a line the person typed after the answer (a new job).

## Why do two presses, two tabs or a reload start one round?
- The answered request is claimed under its work file's lock before the line is sent; the second one writes no line.
- A claim whose line was never sent (the send was refused) is given back; one left by a broken request is free again after a minute (`WS_TALK_JOB_CLAIM`).
- An answer's line is stored before its changes are applied under the leave; until they are, the open talk does not draw it (`settling` in the work file), else it would be drawn half done and never go on.
- Tabs of one browser tell each other of a decision and of a sent line (BroadcastChannel); any tab reads its talk once when it is entered (ui/assistant-column-other-tab.md).

## Test?
- `tests/workspace_answer_shows_test.php`. PR #18954.

Related: assistant-job-leave.md, ui/assistant-panel-cards-all.md
