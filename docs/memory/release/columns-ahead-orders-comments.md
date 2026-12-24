---
name: columns-ahead-orders-comments
description: Three columns of 2026.11.0 on orders and comments that are there before the code that reads them: each one's poll, its reader and PR, and what a dropped job takes out before the release
---

## Which columns of `orders` and `comments` are there before the code that reads them?
| Column | Poll | The job that reads it |
|---|---|---|
| `comments.announced_timestamp` | 441 | a comment is announced to its followers once (PR #19548); the step also stamps every comment published at the update |
| `orders.erp_invoiced_outside` | 444 | an order invoiced outside Pinegrap leaves Invoice an Order (PR #19568) |
| `orders.payment_driver` | 435 | refund and cancel ask the provider that took the card (issue #19407, branch `fix/payment-provider-of-the-order`) |

## What do the jobs have to do?
- They read the column behind `pg_schema_has()` and leave the migration file and `baseline.sql` alone.
- A job that lands removes its row here. A job that is dropped takes its column out of the open version's step, its call and `baseline.sql` before the release: a released version's schema stays (`released-vs-open-version.md`).

## Which comment is missed by the stamp's fill?
- One published after the upgrade and before PR #19548 lands keeps 0, which reads as "not announced yet". The step is not run again on a site that has it; the job's PR has to allow for it.

## Why do the two columns of `orders` not share one ALTER?
- Where the server adds a column in place both take no time; elsewhere the helpers copy the table for each column, and a step pauses between two copies (`migration-long-steps.md`). Each step stands alone, so a dropped job takes out its own.

Related: docs/memory/release/how-to-add-migration.md, docs/memory/data/comments-table.md, docs/memory/workflow/schema-step-prs-one-at-a-time.md
