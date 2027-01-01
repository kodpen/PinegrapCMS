---
name: subscriptions-resume-says-gap
description: Access or a membership that ended during a pause and opens again with a later charge (#24089): the question before "Resume", the sentence beside the next charge, when there is none
module: subscription_skip_ends
---

## What is told when a resume leaves days without access?
- Architect (2026-12-31): the rule of the skip (`subscriptions-skip-ends-access.md`): the sentence stands beside the new day for as long as the gap lasts and is said in the question before the resume. In My Account the question comes up only when there is such a gap. No mail goes.
- For a subscription that delivers nothing the day of the charge is named. The day of the charge and that the days between are free do not change (`subscriptions-resume-charge-date.md`), they are only said.
- The question: "The next charge is on … Nothing is charged for the days until then.", then the sentence. The shop reads "No e-mail tells the customer: please tell them yourself." after it.
- Before (#24089) "Resume" asked nothing in My Account, and a customer whose folder had closed read "Active" and the next charge alone.

## What counts as a gap of the pause?
- A date of the subscription's own series after its latest charge is left uncharged, and what the subscription gives by days ends before the charge that comes (`pg_subscription_resume_ends_at()`). What ends, and what keeps it open another way, is the skip's own reading (`pg_subscription_ends_before()`).
- A resume with the date still ahead leaves none, also when the product's days are fewer than its period: that gap is the product's, with or without a pause.
- A skip that stands through a pause counts in the question; beside the charge the skip's sentence stands, once.
- A running row counts only when it was resumed on or after the date left out. The latest `renewed` and `status_active` events are read in one query for all rows; no column.

## Where does it stand?
- `pg_subscription_resume_question()` (My Account: "Resume" opens, then "Yes, resume it"), `pg_subscription_resume_shop_question()` (Subscriptions screen, the card of an assistant's proposal), `pg_subscription_skip_ends_beside()` (both screens' "Next charge"; it needs `resume_ends` in the row and reads nothing itself).
- Not beside "Next charge if resumed" of a paused row: the question says it. The API's dry run gives no text, as for the skip.

Tests: `tests/subscription_skip_ends_test.php`.

Related: docs/memory/commerce/subscriptions-skip-ends-access.md, docs/memory/commerce/subscriptions-resume-charge-date.md, docs/memory/commerce/subscriptions-account.md
