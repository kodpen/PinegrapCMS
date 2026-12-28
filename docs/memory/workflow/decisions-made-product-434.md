---
name: decisions-made-product-434
description: Decisions made, product part 434 (2026-12-28): an assistant's change whose record lies in the Recycle Bin keeps waiting and works after a restore; nothing is written to a record in the bin
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-433.md`.

## What becomes of an assistant's change whose record lies in the Recycle Bin? (architect, 2026-12-28)
- One rule for every kind that goes to the bin (product, stock, product group, page, file): what can be restored keeps its change waiting, what is gone for good closes it.
- A press refused because the record is in the bin writes nothing and leaves the card waiting with the refusal on it; after a restore Apply works. Before, that press closed the change as failed, and a restore did not help.
- Nothing is written to a record in the bin: a page's title and description are refused there too.
- Gone for good (deleted, or the bin emptied): the change closes at the next press and says the record was deleted. A waiting card still ends by its own decision time.
- A chain stops at its step as before. A delete of what lies in the bin already stays failed, with the reason on the card.
- The same holds already for an editor's change to a binned page (`designer/content-proposals-deleted-page.md`).

Related: docs/memory/designer/content-proposals-deleted-page.md, docs/memory/workspace/pinegrap-ai-design-writes.md
