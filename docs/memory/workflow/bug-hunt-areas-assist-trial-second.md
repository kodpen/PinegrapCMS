---
name: bug-hunt-areas-assist-trial-second
description: Bug hunt of the assistant box trial and second assistants (2026-12-08, #14440): three fixes, what read clean, issues #14442 and #14443
---

## Which area was it?
- The flow box "Complete with an assistant": its trial (Try on the box's panel) and its second assistants ("If it does not answer", "Second pair of eyes"): `includes/workspace/assist_trial.php`, `assist_second.php` and their tests. PR #14440.

## What was fixed?
- A trial kept only the last `write_translation` call's texts of a language: the tool adds them up from the answer's list, empty in a trial. `ws_assist_trial_args()` adds them up from the trial's own list (translation kinds reach `propose_change` only through that tool).
- A review answer with "#12 not suitable" and a later "#12 suitable" applied #12 at once: the last line won. In `ws_assist_second_verdicts()` a not suitable line now stands.
- A review by Pinegrap AI or a model assistant wrote each record it read as an item of the job (counted as looked at, a card row, and in a list the last item's record became the next run's cursor). `ws_assist_second_state()` gives the review item 0.

## What was read and found clean?
- The trial: its node and flow 0 kept apart from the box, the pick and "Next 3 records", the skip check, the estimate and cost line, the rows, the arrow and the boxes that would send, the stop past Longest time, the refusal on every apply path, held questions and notes.
- The second assistants: the keys and their normalizing, the fallback's due time and wake, the hand-over (cancel, card sender, list item), the review request's mark, its brief and tools, verdicts kept and tokens summed, Approve all and "When the time ends: Apply" leaving a row set aside, the card's lines.

## What is left?
- #14442: when the fallback and the second pair of eyes name the same assistant, after the hand-over no review is asked and proposals apply at once (needs a decision).
- #14443: a trial's proposals count in the site's changes a day (`ws_assist_changes_cap()` in `assist_jobs.php`, outside the area).
- Not tried on a sandbox: the three fixes are in code no panel screen draws differently.
