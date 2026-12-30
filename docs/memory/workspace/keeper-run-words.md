---
name: keeper-run-words
description: Who reads what a run of the Site keeper found and why it failed: administrators alone, on its card and its screen, never in a channel message; what everybody else reads instead (#22552)
---

## Who is told what a duty found?
- Architect (2026-12-28): whoever may read the keeper (`ws_site_keeper_may()`) and nobody else. For these jobs it stands in place of the general rule of `ws_assist_told()`: a person who could open every record the run read is still not told. The records it names are asked one by one, as always.
- Before, the rule asked who may open the run or decides on it, and a duty's flow is nobody's: nobody at all was told, and the card said "There was nothing to look at in this run." of a run that had found something.
- An administrator holds every right the keeper reads by (role 2 without people, settings and design reviews), and it reads no channel. One exception: it sees the tasks it made where they stand, so a run that read tasks is told to those who read its report channel (`ws_assist_told_keeper()`).

## Where do the words stand?
- On the card and on "Latest runs", asked anew at each reading; "Run record" on the card leads an administrator to `site_keeper.php?run=<job>`, which opens that run, an older one over the list.
- Never as the text of a channel message, also where every reader is an administrator today (`ws_assist_told_channel()` says no): a reader may join later, and the channel's search, summaries and assistants read a message.

## What stands there once every change was applied?
- All by the run's own permission, standing or undone since (`by_job` of `ws_assist_words_counts()`: `applied_by_kind` "assist", also when the box's time ended; a page design's `by_job` note): the site's count alone ("Applied 2 changes.", "Applied 1 of 2 changes.", "2 changes undone."), on the card, under "Latest runs" and in the API's `summary`. The assistant wrote before that was known, unless it was told of its changes.
- One or more by a person: its words stay under "Written when it was proposed:", as they are why it was proposed. One that waits or was refused, or an undone one a person had applied: the general rule (`workspace-flows-assist-words.md`).
- The words left out stay in the job's `config.said.text`, which no screen shows then. An undo does not bring them back: it leaves `applied_by_kind` and the `by_job` note as they were. A report that also told of something else is left out whole.
- Any other flow's job keeps them: the boxes after it, a mail among them, read them in `answer`.
- Symptom: "not published, it waits for approval" under an article the run had published, also after a person undid the publishing.

## What does everybody else read?
- "It wrote down what it found. The administrators read it on the Site keeper's screen.", and after the kind of a failure "The administrators read more on the Site keeper's screen."
- For any other job whose words are held back: "It read records you may not open, so what it wrote is not shown.", also where it ended with nothing to do (`ws_assist_told_held()`).
- The set-up says the same of a team's public channel (`ws_site_keeper_channel_note()`).

Tests: `tests/workspace_assist_told_test.php`, `tests/site_keeper_runs_test.php`, `tests/workspace_flow_assist_words_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-words.md, docs/memory/workspace/workspace-flows-assist-told.md, docs/memory/workspace/keeper-runs-screen.md, docs/memory/workspace/site-keeper-duties.md
