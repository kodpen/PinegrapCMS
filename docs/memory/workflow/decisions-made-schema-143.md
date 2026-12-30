---
name: decisions-made-schema-143
description: Decisions made, schema part 143 (2026-12-30, owner poll 13410): subscription_events.detail is widened to 2048 characters in 2026.11.0, the version that creates the table
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-142.md`.

## Is `subscription_events.detail` widened? (owner, 2026-12-30, poll 13410)
- Owner (2026-12-30): "Genişletilsin, bu sürümde". `subscription_events.detail` goes from VARCHAR(255) to VARCHAR(2048) NOT NULL DEFAULT '' in 2026.11.0.
- Why: when the bank asks for a confirmation on a Stripe renewal, the link the customer confirms with is kept in this column. A link longer than the column was written empty, the customer could not confirm, and a held renewal with no outcome ends after 7 days (`commerce/subscriptions-held-renewal.md`).
- That Stripe's link is longer than 255 characters was expected, not measured with a real account.
- 2026.11.0 creates the table and no released site has it, so the creating step takes the last shape (`release/open-version-creates-last-shape.md`): the CREATE TABLE line, a catch-up step with `install_modify_column()` before `version_end` for a database that created it earlier, and `baseline.sql`, in the PR of the fix (#23723).

Related: docs/memory/release/open-version-creates-last-shape.md, docs/memory/commerce/subscriptions-held-renewal.md
