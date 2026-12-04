---
name: workspace-flows-editor-phone-bar
description: Flows editor bar under 768 px (issue #13279): a 48 px head row (name, state dot, Publish, ⋯ with About this flow) and a tools row that never wraps and scrolls sideways
---

## How does the bar sit under 768 px?
- Two rows that never wrap (issue #13279). The head row, about 48 px: the name taking the room left (a long name cut), the state as a dot (`.wsf-status` drawn without its words; its `title` is the state and the save state, e.g. "Draft · Draft saved"), Publish, ⋯. Publish and ⋯ get a 44 px touch area (`::after`). "Draft saved" is visually hidden; a failed save or a conflict (`.fg-danger`) still shows its words and Retry.
- The chevron of the flow's card (`.wsf-name-more`) is hidden: ⋯'s first row "About this flow" (`md:d-none`, a line under it) opens the same card and focuses it; Esc gives the focus to ⋯. On a flow whose only ⋯ row is that one, ⋯ is `md:d-none`.
- The tools row (`.wsf-bar-tools`): Canvas / List, Problems as its icon and count (`.wsf-problems-count`; the words stay its name in `.wsf-problems-words`), Runs, Try, "Add a box" (`ui.addBox`, moved there from above the canvas), one line with `flex-wrap: nowrap`, scrolling sideways, no scrollbar.
- A bar window (`.wsf-pop-wrap`) is `position: static` there: the card and the Problems list hang from the bar, not their button, so the scrolling row does not clip them.
- Before, at 360 px `nav.wsf-bar` wrapped into three rows (127 px) and "Add a box" took a row of its own: 240 px before the first box. Now the bar is 87 px. The flow window over a channel (`flowLayer()`) has the same bar and rows. Pinned by `test_workspace_flows_bar_phone_rows`.

## Why?
- Owner (2026-12-04): on a 360 px phone the Flows editor's buttons came piled up. The bar keeps its own parts; it is not of the document head family (`ui/document-head.md`), only the phone shape is the same. The tools row scrolls as a list's bulk buttons do (`ui/list-screen-phone.md`).
- Nothing changes from 768 px up (`workspace-flows-editor-fit.md`, "How does the bar wrap?").

Related: docs/memory/workspace/workspace-flows-editor-fit.md, docs/memory/workspace/workspace-flow-layer.md, docs/memory/ui/document-head.md, docs/memory/ui/list-screen-phone.md
