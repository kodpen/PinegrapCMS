---
name: decisions-made-schema-95
description: Decisions made, schema part 95 (2026-12-24): owner poll 468, a fixed-list (ENUM) column whose kinds the code checks is turned to plain text on the architect's word; two e-mail columns first
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Parts 93 and 94 are written by the schema batch PRs of 2026-12-24.

## May a fixed-list column be turned to plain text without asking each time? (owner, 2026-12-24, agent channel poll 468)
- Asked: the kind of an automatic e-mail is stored in `email_campaign_profiles.action` and `email_campaigns.action` as an ENUM; a kind outside the list is saved empty without an error, so every new kind ("Access ends soon", the store credit e-mails before it) needed a schema step and a question. The same morning he had answered poll 465 for the four level columns of Order Reports with "Düz metne çevrilsin".
- Owner: "Çevrilsin ve kural olsun". The two columns become `VARCHAR(40) NOT NULL`, the defaults as they were; stored rows stay. From now on an ENUM column whose kinds the code checks is turned to plain text on the architect's word when it needs a new value, and he is not asked again.
- Still asked: a new table, a new column, a drop.
- Not chosen: "Yalnız bu ikisi çevrilsin", "Listeye değer eklensin".

## When does the architect say yes? (architect, 2026-12-24)
- All three hold: the code has one list that every write passes (form, import, API); nothing reads the column's order or its numeric value; no index or key breaks at the new length.
- The step is `VARCHAR NOT NULL` with the default the column had, idempotent by reading the type, in the coordinator's schema batch (`schema-batch-pr.md`); the PR's record names poll 468.
- An ENUM the code does not check gets its list in code first, in the same PR; a write with a kind outside the list is refused in words, never stored empty.

Related: docs/memory/workflow/schema-batch-pr.md, docs/memory/workflow/decisions-made-schema-92.md
