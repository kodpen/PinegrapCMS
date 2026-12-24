---
name: schema-batch-pr
description: A coordinator's schema batch PR: approved columns of several waiting jobs in one schema-only PR in the migration file's turn; what each step needs, the record, a dropped job
---

## What is a schema batch?
- One PR of a coordinator that holds only migration steps and `baseline.sql`, for columns and tables the owner already approved, each for a job that waits for it. It takes the migration file's turn once, so the reading jobs do not queue behind each other for the file.
- Allowed by the architect on 2026-12-24, when four coordinators each had several approved columns waiting.

## What must each step be?
- Approved by the owner: the PR body names the poll for every column. Nothing rides along unasked.
- A function of its own with the idempotent helpers, and its own `[SCHEME]` item in the body.
- A type change reads the column's type first and leaves stored values as they are.
- Rerun twice on a development database.

## Where is the record?
- A memory file names, for every column, the poll and the job that reads it. An approved column that no memory file has yet gets its record in the batch PR, as the next free schema part of the decisions list.
- A reading job that is dropped takes its column out before the release: a column nothing reads does not ship.

## What does it not hold?
- No reader, no screen, no behaviour: those are the jobs' own PRs after the batch has landed.
- One open batch per coordinator. In a merge train a PR with a schema step rides in a train of at most 3,000 product lines, so a red install check names few suspects.

Related: docs/memory/workflow/decisions-made-schema-95.md, docs/memory/workflow/merge-train.md
