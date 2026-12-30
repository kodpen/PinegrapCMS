---
name: decisions-made-product-479
description: Decisions made, product part 479 (2026-12-30, owner poll 13483): the open version's migration file stays as it is; no step is moved, joined, deleted or renumbered before the cut
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-478.md`.

## Is the migration file of 2026.11.0 tidied before the cut? (owner, 2026-12-30, poll 13483)
- No. Owner (2026-12-30): "Olduğu gibi kalsın". The file is not touched: the steps that only mend earlier in-between shapes find nothing to do on a customer's site and stay.
- He had asked for a tidy-up the same day (poll 13376, `decisions-made-product-475.md`); this answer came after the scan below, and replaces that part of it.
- Not chosen: taking out the steps that serve only pre-release sites, once dev, test, his own and the beta sites stand at the last shape (the recommended choice, a day's work); writing every step anew table by table, numbers in order.

## What did the scan of `includes/migrations/2026.11.0.php` find? (architect, 2026-12-30)
- What ships is clean: 202 new tables and 323 columns added to 78 older tables, none without a use in the code, none missing from `includes/install/baseline.sql`; `migration_shape_findings()` is 0.
- The weight is in the file: about 430 step functions, 47 of which only bring a table this version itself creates from an earlier shape to its last one. On a site coming from 2026.4.10 they find nothing to do.
- CI builds a new site and an updated one on six database servers on every PR and compares their shape (`tools/check_install.sh`). Not proven by it: the data steps on a real 2026.4.10 database with a shop's rows, and their time.

## What follows for a PR?
- No PR moves, joins, deletes or renumbers an existing step of 2026.11.0.
- A new schema change still goes into the step that creates the table, a catch-up step in front of `version_end` and the baseline (`release/open-version-creates-last-shape.md`).
- The cut waits for the fixes and the owner's word, not for a tidy-up.

Related: docs/memory/workflow/decisions-made-product-475.md, docs/memory/release/open-version-creates-last-shape.md
