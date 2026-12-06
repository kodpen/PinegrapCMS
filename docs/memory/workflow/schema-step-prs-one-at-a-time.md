---
name: schema-step-prs-one-at-a-time
description: Working rule (2026-12-05): tasks whose PR adds a step to the open version's migration file are given out one at a time, across every coordinator; the measurement behind it
---

## How many schema-step PRs may be open at once?
- One. A task whose PR adds a step to the open version's migration file (`includes/migrations/2026.11.0.php`) is given out only while no other open PR, draft included, changes that file. The next such task waits for that PR's landing.
- Every coordinator keeps it, however many coordinators run: before giving such a task out it reads the open PRs' files (`…/pulls/<n>/files`), as the claim check does (`claim-work.md`).

## Which tasks carry a schema step?
- The plan step says so: a column, a table, an index. A step that only reads the schema, a template step and a look step do not count and are given out as before.

## Why?
- Architect (2026-12-05): measured on the 10 hours before 2026-12-05 00:22 Europe/Istanbul. 62 PRs landed in 12 merge trains; two conflicted, both in that file (#13240 FN4, #13250 OT1), and no other file conflicted.
- Every new step is appended at the same place of the file (`git-branches-and-shared-files.md`), so two open PRs with a step always clash. The other shared files are kept out of PRs (Working mode 7); this one cannot be, a schema change exists only as its step.
- Schema steps are few, so the wait costs little, and a third coordinator can then work beside the other two without a conflict.

## What happens to a PR that conflicts there anyway?
- Nothing new: the merge train settles it, both steps kept in the order they landed (`merge-train.md`). The worker does not merge `development` after the `ready` label (`session-lifecycle.md`).
