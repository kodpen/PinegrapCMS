---
name: assistant-column-floating-parts
description: Which layer a menu, popover or dialog of the Assistant column goes into: pgUI.overlayHost(the talk), so it stands above the canvas window, the Page Design Studio or the dialog the column sits in
---

## Where does a floating part the Assistant column opens go?
- Into `pgUI.overlayHost(<the talk's own element>)`, never into `document.body`: the column itself is moved into the open window (`assistant-panel-over-window.md`), a `<dialog>` in the browser's top layer, and what hangs off the body stays behind it whatever its z-index.
