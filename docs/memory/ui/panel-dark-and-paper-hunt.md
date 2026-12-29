---
name: panel-dark-and-paper-hunt
description: Hunt over the panel's screens in the dark look (measured contrast, canvas, SVG) and on paper (PDF, A4 upright and across): what was walked, what was fixed, what was left
---

## What was looked at?
- Dark: 66 screens at 1440 and 390 px, every menu, drawer, picker and dialog opened by a script that lists text under 3:1; by eye the flow editor, Planning Board, task drawer, charts, share pages, guest's conversation, sign-in, certificate check, refused fields, selected rows, disabled buttons, a card being dragged.
- Paper: 77 screens as PDF, upright and across, from both looks: ERP reports, orders, packing slip, My Calendar, boards, notes, conversations, Site Log, share pages.

## What was fixed (#23272)?
- My Calendar's week printed the hours in sight; long lists began on the second sheet: `panel-printed-pages.md`.
- A task board cut titles, due dates and figures; a conversation and a clipped log line now say on paper what is left out (`.pg-paper-note`).
- The flow editor's panes covered the boxes of the canvas.
- A shared board printed one column upright and lost the last across; a shared table lost columns; a guest's conversation printed the messages in sight, pale grey from a dark device. All in the print block of `workspace_guest.css`.
- The starter themes paint every paragraph over a cover picture white, so the message of a refused sign-in was white on pink, in both looks: `livesite.src.css` and `livesite.min.css` (built by no tool) give the box's words the box's colour.

## What is no fault?
- Low figures a script reports in the middle of a fade, on "Edit dashboard" (dimmed on purpose), on `design_examples.php`, on a flow's invisible click line, on an option badge in the colour somebody chose.
- Text editors and label canvases stay white in the dark look.

## What was left?
- An open task drawer is a dialog and is not printed; the list behind it is. The flow canvas prints the part in sight: a flow wider than the sheet is cut. A print of either would be a new feature.
- Bars drawn as a background (Tax by document type) need the print dialog's "Background graphics"; their figures print.
- The page selects of a course's lessons are narrow on paper.
- Not walked: a signature receipt with a real signature, a cheque, Service Queue's floor screens with people waiting, Firefox and Safari, a real printer.
