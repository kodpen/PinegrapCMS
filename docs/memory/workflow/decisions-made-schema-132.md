---
name: decisions-made-schema-132
description: Decisions made, schema part 132 (2026-12-27, owner's poll 605): ws_profiles.assistant_past, the switch "Look in my past conversations"
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-131.md`.

## Does the switch "Look in my past conversations" get a column? (owner, 2026-12-27, poll 605)
- `plans/assistant-conversations.md` puts a switch of that name into the assistant's menu (step ACH5). His schema answer of poll 565 named three columns and said "nothing else", so the place for the switch was asked.
- He chose "Evet, eklensin; varsayılanı açık": `ws_profiles.assistant_past TINYINT UNSIGNED NOT NULL DEFAULT 1`. On, the assistant looks into that person's own past conversations, and only when the person asks; the person turns it off in the menu.
- Not chosen: the same column with the default off; no column and no switch.
- Written as `ws_profiles.assistant_memory` is (`decisions-made-schema-129.md`): added by one step of the open version with the idempotent helpers, run twice; a read that fails counts as off; the value goes with the profile. The step takes the next free number at its merge.
- What the switch does: `workspace/assistant-looks-in-the-past.md`.
