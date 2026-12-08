---
name: bug-hunt-areas-application-reviewers-ranking
description: Bug hunt of an application programme's reviewers and ranking (application_reviewers.php, application_ranking.php, 2026-12-08): two faults fixed, what read clean, what was left
module: application_reviewers, application_ranking
---

## What was the area?
- Reviewers: category pools, Add reviewer and Remove, declared conflicts, "Give out entries". Ranking: mean and corrected mean, "Needs consensus" and Settle, ranking per category, the shortlist cut, "Start round N". Code `includes/fn/application_reviewers.php`, `application_ranking.php`, the Reviewers and Entries tabs of `edit_application_program.php`; `application_review.php` read only.

## What did it fix?
- A conflict declared in round 1 ("I know this applicant") was forgotten in round 2: "Give out entries" read only the current round's reviews, so the reviewer could be given the same applicant again. `pg_application_assignment_read()` now also reads the programme's conflicts of every round, and `pg_application_assignment_plan()` (new `$round` argument) counts a row of another round only as a conflict.
- On the Entries tab, "Scores changed since the cut was applied" stayed up for good once a decided entry fell out of the cut: "Apply the cut" never takes a decided entry off the shortlist, so pressing it changed nothing. The notice now follows `pg_application_cut_stale()`, which says what a new press would change.

## What read clean?
- Pools: a reviewer of every category (`categories` NULL) is in each pool; numeric category values keep working as array keys; load carried between categories without counting twice.
- Re-runs: kept, dropped and new reviews; a second run changes nothing; Remove keeps sent reviews and conflicts and marks the row removed.
- Combining (scores times 100, 4-decimal rounding), the consensus flag on the ranking score, Settle only from "Needs consensus", ranking and the cut (ties never split, the cut line a prefix of the ranking), the next round's guard and its conditional `round` update.

## What was left?
- "Start round N" moves every shortlisted entry, a decided one too (the cut keeps a decided entry's flag). Whether a rejected or accepted entry should go on to the next round is a product question, not changed.
- Lowering "Reviewers per entry" keeps the unstarted reviews already given beyond the new number: the documented keep rule, not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/application-review-reviewers.md, docs/memory/core/application-review-ranking.md
