---
name: decisions-made-product-175
description: Decisions made, product part 175 (2026-12-06): Duplicate of a common region made a shared component makes a converted copy with a copy of the component; nothing is refused
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-174.md`.
- This one is the architect's, a technical choice; it was not asked of the owner.

## What does Duplicate make of a common region that was made a shared component? (architect, 2026-12-06, agent channel message 799, #13924)
- Found by a bug hunt: Edit Common Region's Duplicate copied the row's content, which for a converted region is the content kept from before the conversion (the undo). The copy was a plain region showing the old content, on the site and in the list's Content Preview, and nothing said so.
- Decided: the copy is a converted region too and shows what the site shows now. The new row is made as before (the kept content becomes the copy's own undo), then a copy of the component by the function the Page Design Studio's component duplicate uses, tied to the new row, opened to content editors, with the grants carried as a conversion does (`designer/common-region-to-shared-component.md`).
- Both or neither: when the component's copy cannot be made no region row stays, and the screen says why.
- Who may: who may duplicate a region before. The Duplicate link stays.
- Not chosen: refusing Duplicate and pointing at the component's own duplicate. That makes a component, not a common region, so no second region tag with this content could be had without typing it again.

## What does it change for running sites?
- No schema. A copy made before the fix stays a plain region with the old content; nothing rewrites it.

Related: docs/memory/workflow/decisions-made.md, docs/memory/designer/common-region-to-shared-component.md
