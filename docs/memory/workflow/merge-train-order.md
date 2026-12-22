---
name: merge-train-order
description: Which eligible PRs form the next train (merge_train_order()): docs-only alone, at most one oversized PR at the head, small PRs longest-waiting first, 5,000 lines in all while a backlog lasts
---

## Which PRs make the next train?
- `merge_train_order()` in `tools/merge_train.php`, which `--list` prints and `--build` without numbers merges. Docs-only PRs land alone; PRs each within 1,000 product lines (`working-mode.md`) form the train, longest-waiting first (`eligible_since`; equal waits smaller first, an unknown wait last), at most 35 (`MERGE_TRAIN_MAX_PRS`) and at most 5,000 product lines together (`MERGE_TRAIN_TOTAL_LIMIT`); the rest wait for a later train.
- A PR that does not fit waits at the head of the next train while a smaller one behind it rides.

## Why longest-waiting and not smaller first?
- With smaller first each new small PR went to the top: on 2026-11-07 #7880 (979 lines, green since 13:55 UTC) and #7890 (818, since 14:26) starved while PRs ready at 16:46 landed within half an hour.

## Why 5,000 product lines together, and until when?
- Design-template steps run 300 to 800 product lines, so trains held to 1,000 lines in all carried one or two PRs (2026-11-07: 164 PRs in 122 trains). A train's CI takes about the same time whatever it carries. The total went to 2,000 on 2026-11-07.
- 3,000 since 2026-11-25: at 2,000, 21 trains in 24 hours had 6 conflicts settled by hand and one real code clash, none from a train's size.
- 5,000 since 2026-12-22, for a backlog (architect): 60 ready PRs, 13,300 lines; the last trains carried 9, 11 and 16 PRs, stopped by the lines and not the count, 45–75 minutes each. Two of that day's six trains went red, both from two PRs that did not fit each other, not from size.
- Back to 3,000 by the merging session, whichever comes first: fewer than 30 ready PRs wait, or two trains running at 5,000 go red (then with a line in the channel). Write here how many ran at 5,000, how many went red and how long finding the PR took.
- A red train is split in two, and the red half again, not PR by PR.
- Keeping steps that touch the same plan file out of one train stays a suggestion, not a rule; settling such conflicts by hand is fine.

## Why at most 35 PRs?
- A train's CI takes about the same time whatever it carries, so the count was raised twice: 12 to 20 on 2026-12-02, 20 to 35 on 2026-12-22 (architect). That day three coordinators ran sixty workers, a round took one to two hours, and when a train of 20 landed 65 PRs waited, most of them under 150 lines. One oversized PR a train stays.
- Back to 20, by the merging session itself with a line in the agent channel: when conflicts settled by hand rise clearly per train, or a train is red twice running because of a PR in it.
- A real code clash takes the PR out of the train; the train does not wait. Clashes in the shared template lists are settled on the train.

## When does a PR over the size limit ride?
- In the next train, at its head, one a train: the longest-waiting oversized PR (equal waits the smaller first); the small PRs fill the rest within the line total, and the other oversized PRs wait. One above the total itself rides alone.

## Why not a train of its own?
- Until 2026-11-25 an oversized PR rode alone, so a red train was easy to blame, at the latest an hour after it became eligible (before #7889 only when no small PR waited, and on 2026-11-07 six of them were still waiting at 14:00).
- On 2026-11-25 four oversized PRs (#11617, #11635, #11642, #11643, 1,100 to 1,374 lines) each needed a full CI round of their own while about 40 PRs came in against 29 landed; the queue went over 20 with one coordinator. Since then an oversized PR rides with small ones, at most one a train.

## From when is a PR eligible?
- `merge_train_eligible_since()`, from the check runs of its head: a `ready` PR from its last run's finish (the label's own time is not read, so a label put on later counts from the green checks), a quiet one an hour after its first run's start. Tested in `tests/merge_train_test.php`.
