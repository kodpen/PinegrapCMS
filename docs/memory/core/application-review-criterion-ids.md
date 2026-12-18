---
name: application-review-criterion-ids
description: How a programme round's criterion ids (c1, c2…) are given on the Set-up save, and why a removed criterion's id is never given again (cid_top)
module: application_programs
---

## How are criterion ids given?
- Each criterion of a round in the `rounds` JSON has an id `c1`, `c2`…; a posted row keeps its id across saves (hidden `cid` on the Set-up screen).
- A new row (Add a criterion, or a template copied over the round, whose rows come with no id) gets the next number above every id the programme has given: the stored rounds' ids, their `cid_top`, and the posted ids (`pg_application_program_input()`, third argument the stored rounds).
- Every saved round carries `cid_top`, the highest number given, so a removed last criterion is not given again after the save that removed it.

## Why is an id never given again?
- Started and sent reviews keep their scores by criterion id (`application_reviews.scores`). Before PR #16214 a new criterion took the first number free on the form, which was a removed criterion's: a started review showed the old score under the new criterion and a send counted it, and the Report put the old criterion's sent scores under the new one.

## What is still not handled?
- Removing a criterion leaves its scores in started reviews' JSON; they are not shown or counted, since the screen, the weighted sum and the report read only the round's current ids.

Related: docs/memory/core/application-review-programme.md, docs/memory/core/application-review-my-reviews.md, docs/memory/core/application-review-report.md
