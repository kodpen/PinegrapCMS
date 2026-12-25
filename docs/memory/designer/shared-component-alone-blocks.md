---
name: shared-component-alone-blocks
description: A block placed while a shared component is open on its own goes into the component, whichever way it came (palette, drag, paste, the Assistant); what cannot go in is refused with a message
---

## Where does a block go when a shared component is open on its own?
- Into the component. The tab's tree is `root > shared_ref` and Save writes only the component's own tree (`shared-component-opened-alone.md`), so a block left on the root was lost without a word: Save said "There are no changes to save." (#18034, PR #18086).
- `_sdComponentTakeIn()` is the first line of `render()`, which runs after every change. What stands before the placement goes to the component's start, what stands after it to its end; `_sharedDirty` is set. No way of adding a block needs a rule of its own, and a new one is covered as long as it ends in `render()`.
- A component's top element is not always a `root`: a header made a shared component has `<header>` on top, an announcement `<p>`. The drop rules (`canDrop()`) of that element decide. A column that cannot stand there comes in a row, or a container and a row (`_sdComponentFit()`).
- `_sdWrapForParent()` wraps nothing on this tab: the component is no page root.
- In a component with open fields the rest is read-only until "Edit the component"; placing a block starts that editing, so the new block can be worked on.

## What is refused, and how is it said?
- "This block cannot go into the shared component.": the top element does not take it (a section into a `<p>`).
- "A shared component cannot be placed inside itself.": Duplicate on the component's own row, or a component that holds it.
- "This tab is the shared component itself: it cannot be removed or replaced here.": Delete, Detach or a change that leaves the placement out. The placement is put back; what stood in its place is not taken, as a Detach would otherwise double the content.
- A refused change leaves no undo step. A system widget is asked first (`_sdComponentRefuses()`), as placing one creates its row on the server.
- Parts of a detail widget placed outside it ("PARTS ANYWHERE") are not offered here: there is no page to put them on.

## How does the Assistant find a section it has just added?
- The section left the tab's tree for the component's, maybe under a new id, before its blocks are placed. `apply()` keeps the proposal's nodes by the id it gave them (`_sdAiBlocks`), and `_sdAiBlockOf(id, root)` looks in the tab's tree, then there (#18183).
- Blocks, library entries, pictures, lists bound to a collection and values moved to variables all ask it. A new kind of place does too, never `findNodeById(…, tree)` alone.

## How is it tested?
- `tests/designer_component_alone_blocks_test.php` runs the functions under Node.
- On a sandbox: `edit_system_style.php?id=<design>&component=<id>`; `StyleDesigner.aiBridge().apply(tree)` stands in for the Assistant.

Related: docs/memory/designer/shared-component-opened-alone.md, docs/memory/designer/palette-insert-at-selection.md
