---
name: shared-component-canvas-boxless
description: How the Studio's canvas draws a shared component in a row, a flex or grid box, a list and a table cell as the page does: no box of the editor's own between the parent and the component's element
---

## Where does a shared component's element stand on the canvas?
- Where it stands on the page: a direct child of the parent it is placed in. The page prints the component's tree in place of the `shared_ref`, with nothing around it.
