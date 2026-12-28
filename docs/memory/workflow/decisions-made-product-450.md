---
name: decisions-made-product-450
description: Decisions made, product part 450 (2026-12-28): a locked layer of the Artifact Canvas keeps its colours and font when a Look is applied, and the line after it says how many were left
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Does a Look change a locked layer of the Artifact Canvas? (architect, 2026-12-28, #22808)
- No: a locked layer keeps its colours and its font, whichever way the Look is applied, and the line after applying says how many locked layers were left.
- Why: the lock guards a layer's look everywhere else (#22507, `ui/image-editor-locked-panel.md`); a locked logo must not change colour. The cost, a locked text that can be hard to read on the new ground, is what the line is for.
- Running sites: nothing stored changes; a canvas saved with a Look stays as it is.

Related: docs/memory/ui/image-editor-looks-locked.md, docs/memory/ui/image-editor-locked-panel.md
