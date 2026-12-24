---
name: touch-press-area
description: Small panel controls (icon buttons, the list's sort headings, switches, the dialog's close cross) under a finger: a 44 px press area by an invisible layer, the drawn control and its row unmoved
---

## How does a small control get 44 px under a finger without moving its row?
- By an invisible layer of the control itself, an `::after` larger than the drawn box, in one block of `backend.src.css` under `@media (pointer: coarse)`. The drawn control, its row and every distance stay as they are, and a mouse sees no change.
- The layer ends where a neighbour's begins: two controls that stand closer than 44 px share the room between them, neither covers the other.
- A control that cannot reach 44 px that way needs a new layout; it is not forced.
