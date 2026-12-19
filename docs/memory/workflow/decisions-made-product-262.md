---
name: decisions-made-product-262
description: Decisions made, product part 262 (2026-12-19): starting the next round of an application review carries only shortlisted entries with no decision or on the reserve
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Which entries does "Start round N" carry on? (owner, 2026-12-19, agent channel poll 322, channel message 4321)
- Before: the button on the Entries tab carried every shortlisted entry into the next round, also the decided ones (rejected, declined, accepted), which then fell back into review (`core/application-entries-hunt.md`, #16698).
- Offered: only the undecided and the reserve; all as before. Owner: "Yalnız kararı verilmemiş ve yedekteki başvurular taşınsın".
- So: only shortlisted entries with no decision, or on the reserve, go to the next round; a decided entry stays in the round it ended in. No schema.
- The architect's, not his (channel message 4339, the answer under the poll): the confirm text and its count read the same set and say how many decided entries stay; entries carried earlier are not touched.

Related: docs/memory/core/application-entries-hunt.md
