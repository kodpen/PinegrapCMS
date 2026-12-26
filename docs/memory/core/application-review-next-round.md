---
name: application-review-next-round
description: "Start round N" on the application review desk: which shortlisted entries move on (undecided and waitlisted only), the confirmation's count and leave-behind sentence, the round guard
module: application_ranking
---

## Where is it?
- The head of a programme's screen (`edit_application_program.php`, `submit_next_round`); code in `includes/fn/application_ranking.php`.

## Which entries move on?
- The head's button "Start round N" shows on a closed programme with a next round set up, disabled when no entry would move (`pg_application_next_round_ready()`).
- It moves the shortlisted entries with no decision or on the waitlist (`pg_application_moves_on()`), scores, flags and `shortlisted` cleared, a waitlisted one keeping its decision; raises the programme's `round` under its `round = ?` guard; writes `next_round` with `entries` (moved) and `stayed`.
- Accepted, rejected and declined entries stay in the round they ended in, as do entries off the shortlist; reviews keep their round. Then "Give out applications" on Reviewers gives them to the round's pools.
- The confirmation's count and the move read one set, `pg_application_round_move_set()`; decided entries left behind get one more sentence, "{N} decided applications stay in this round." (`pg_application_round_stay_text()`). Tests: `tests/application_round_test.php`.
- Owner (2026-12-19): only undecided and waitlisted applications are moved; a decided application is finished, and giving it out again would make reviewers judge it twice.

## What about entries moved before?
- The set is read from the programme's current round only and the update keeps `round = ?`, so entries moved in earlier rounds are never touched; a double press or two people move the shortlist once.

Related: docs/memory/core/application-review-ranking.md, docs/memory/core/application-review-decisions.md, docs/memory/core/application-entries-hunt.md
