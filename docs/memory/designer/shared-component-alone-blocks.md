---
name: shared-component-alone-blocks
description: A block placed while a shared component is open on its own goes into the component (palette double-click, drag, paste, Move…, Duplicate, the Assistant); what cannot go in is refused with a message
---

## Where does a block go when a shared component is open on its own?
- Into the component. The tab's tree is `root > shared_ref` and Save writes only the component's own tree (`shared-component-opened-alone.md`), so a block left on the root was lost without a word (#18034).

Related: docs/memory/designer/shared-component-opened-alone.md, docs/memory/designer/palette-insert-at-selection.md
