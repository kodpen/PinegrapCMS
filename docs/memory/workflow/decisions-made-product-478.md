---
name: decisions-made-product-478
description: Decisions made, product part 478 (2026-12-30, owner poll 13474): the record texts that piled up in the translation store stay as they are; no clean-up step, no column, no sweep
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-477.md`.

## Are the texts of deleted form records that piled up in the translation store removed? (owner, 2026-12-30, poll 13474)
- No. Owner (2026-12-30): "Olduğu gibi kalsın". Nothing is deleted: no step of the update to 2026.11.0 clears texts no page or record uses, `translation_strings` gets no column for a keep period, and no job sweeps them.
- What the poll told him: such texts lie in the store on sites of the released version too and can carry personal data; from 2026.11.0 a deleted record's text goes at once, but an older one cannot be told from the text of a page the site no longer shows.
- Not chosen: one clean-up at the update (the recommended choice; its price was a hand-corrected translation of content shown again later); a standing rule that deletes an unused text once the Recycle Bin's period has passed, with a new column.

## What stays in force beside it?
- A deleted record's texts leave the store with the record (#23740).
- A text whose owner is gone is given to nobody over the API, MCP or the guest filter (#23741).
- Architect (2026-12-30): when a form record's use passes to a new wording, the old wording that no use names any more goes; a small PR of its own after #23740.
- `pg_tr_uses_prune()` keeps a deleted or binned page's texts for a restore, as before (`core/content-translation-uses.md`).

Related: docs/memory/workflow/decisions-made-product-476.md, docs/memory/core/content-translation-uses.md
