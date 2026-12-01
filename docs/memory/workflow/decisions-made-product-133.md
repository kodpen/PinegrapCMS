---
name: decisions-made-product-133
description: Decisions made, product part 133 (2026-12-01): the add-on system's addons table and its steps AH4 to AH8 wait until 2026.11.0 has shipped
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-130.md`.

## When does the add-on system's table come? (owner, 2026-12-01, agent channel poll 11, message 235)
- Before: the part before the release was started on 2026-11-15 (AH1 to AH3 landed); AH4 waited for the owner's yes to the new `addons` table, and the tool listed AH4 to AH8 as free steps.
- How it came up: the owner asked how many plan steps were left (message 233); five of them were these.
- The question: whether the `addons` table (slug, version, enabled, settings with sealed secrets, run migration labels, faults, installed at, enabled by) is added and the steps start.
- Owner: "Lansmandan sonra".
- Decided: no `addons` table and none of AH4 to AH8 before 2026.11.0 has shipped. It agrees with his rule of 2026-10-30 (#3344, not in 2026.11.0).
- The architect's part: after the release the steps are given out by the architect's word in the channel, the table then goes into the version open at that time; the yes to the table itself is asked again then, with the design note as it stands.
- Running sites: nothing changes; AH3's one door (`pg_announce()`) stays as landed.
- Plan: `plans/addon-hook-system-steps.md`.

Related: docs/memory/workflow/decisions-made-product-130.md, docs/memory/plans/addon-hook-system-steps.md
