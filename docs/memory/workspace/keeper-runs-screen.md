---
name: keeper-runs-screen
description: "Latest runs" on the Site keeper's screen (site_keeper_runs.php): which runs are listed, what a run shows as it opens, "Undo this run" and the reason that goes into the notebook
---

## Which runs are listed?
- The jobs of this keeper's flows (`ws_keeper_runs()`), the newest first, 20 at once, "Older runs" for more, one duty by the list at the head. No trial, and none from before this keeper was set up.
- They are asked by the keeper's flows (`idx_box`), as `ws_assist_jobs` has no index on `actor_id`.
- The pill counts what stands: a run taken back says "Undone" here, in its duty's row and at once after the Undo (`ws_keeper_run_stands()`). One of which a part was taken back says both, "1 change applied · 1 undone", in gray (`ws_assist_card_pill()`, the work card too).
- A day of another year carries its year (`ws_keeper_run_time()`), as does "decide by" of a job's record and the trial week's last day (#22752).
- The heading is "Latest runs": the text "Runs" is translated as a count of runs elsewhere.

## What does a run show?
- It is read as its fold opens first (`ws_site_keeper_run`): why it was cut (`ws_keeper_cut_said()`), what it wrote at its end as plain text, and the job record of the flows' run view (`ws_assist_record_data()`, `ws_assist_record_html()`), with what woke it. A new kind of log line needs nothing here.
- A record's tag in its closing words reads as the title, or as the name of its kind for a reader who may not open it (`ws_keeper_run_words()`). Before, `<#form:727>` stood there (#22913).
- `site_keeper.php?run=<job>` opens the page with that run open (the card's "Run record").
- Who is told its words: `keeper-run-words.md`. Records are named by the reader's own right. Where one of them may not be opened, the assistant's words are left out and the fold says so.
- A run that was refused something outside its permission leads to "Change the duties"; words taken out of its report and a change that rested on nothing read do not (`ws_keeper_run_wanted_more()`, PR 22711).

## What does "Undo this run" do here?
- It is offered while something can go back. A draft it wrote counts while nothing was written to it since, and Undo then deletes it. Taking its publication back is such a write: the draft then stays, no Undo is offered for it, and the reason stands under the change (`ws_agent_undo_draft_stays()`). Before, the button stood there and answered "Nothing of this run can be undone any more."
- `ws_assist_undo_run()`, after a question. Then "Why did you undo it?" stands in the fold: the reason goes to the lesson of each kind of change this person undid (`ws_keeper_lesson_why()`), which the duty's next runs read. Saved with nothing written it asks for the reason.
- The run's number comes from the browser: `ws_keeper_run_of()` finds a run of the living keeper alone.

## How fast is it? (sandbox, 2026-12-28)
- The whole screen 95 queries, about 36 ms, 202 KB with 44 runs; a run is asked by itself.

## How does a person judge a run?
- "Good" and "Not like this" at the foot of an open run that ended, while its duty is allowed (`ws_keeper_judge_html()`, `ws_keeper_judge()`). "Not like this" needs a reason. It is a line of the notebook; a later judgement takes the place of the one before, and what was said stands under the buttons.

Tests: `tests/site_keeper_runs_test.php`.

Related: docs/memory/workspace/keeper-running-screen.md, docs/memory/workspace/keeper-notes-screen.md, docs/memory/workspace/site-keeper-alone.md
