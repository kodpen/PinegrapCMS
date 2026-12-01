---
name: dialog-tall-content
description: Plan (owner 2026-11-30): a dialog taller than the screen keeps its buttons in reach: first the confirmation's body scrolls, then every dialog's by one rule; DT1 to DT3
priority: 8
---

## What is asked?
- Owner (2026-11-30, the architect's window, a picture of Designs › "Shared components and system widgets" › "Delete selected (254)"): "kaydırma çalışmıyor bu yüzden onaylayamıyorum. bu ve bunun gibi modal içindeki onaylarda genel bir sorun var."
- What he met: the confirmation names the ticked rows and every page each is used on; a footer used on some 150 pages makes the text many screens long. It runs out of the dialog's box, "No" and "Delete (254)" stand far under the screen's edge, and neither the dialog nor the page scrolls.
- Cause, measured in a browser that day (window 720 px high, a body of 120 lines): Bootstrap 6 gives an open `.dialog` a height limit and `overflow: visible`; only `.dialog-scrollable` lets `.dialog-body` scroll. `pgConfirm()` (`assets/js/backend.src.js`) builds `dialog pg-dialog-centered` without it: the button's lower edge stood at 5,963 px. A modal dialog is in the top layer, so the page behind cannot be scrolled to it.
- The same holds for every dialog without the class: about 95 of some 130 (counted by class name in `pinegrap/`, PHP and JavaScript).
- Tried the same day: `overflow-y: auto; min-height: 0` on the body, and a `form` between the dialog and its body made a flex column, put the button at 675 px with the body scrolling, the body directly inside and inside a form alike.
- Priority 8, the architect's: a fault that stops a person from finishing what they started, ahead of the owner's requests at 6.

## Which rule holds after it?
- No dialog puts its buttons out of reach: head and foot stay, the body scrolls. A foot under a body that scrolls gets its line (`ui/look-sheet-dialogs.md`).
- A confirmation says how many and names the first ones; a list inside it is cut and counted ("+N more"), never the whole data.

## What must it never do?
- Clip a menu, a date picker or a suggestion list that opens inside a dialog's body: DT2 reads where each is drawn before the rule goes in.
- Change a full-screen dialog, the sheet whose page scrolls (`.pg-open-sheet`), or the look of a dialog that already carries `dialog-scrollable`.
- Add the class dialog by dialog where one rule does it: the next dialog written would be forgotten again.

## Which steps? (tests red first; each waits for the one before it)
- DT1 (S) the confirmation: `pgConfirm()`'s dialog scrolls its body. On the Designs screen the confirmation names at most five pages a row, then "+N more" (`pagesMore`, `assets/js/designer_home.js`), and the list's "Used on" cell is cut the same way, the rest behind a "+N more" that opens them. Opened on a sandbox: 254 rows ticked, a window 720 px high, a phone.

- DT2 (M) after DT1: the census and the rule. Every dialog without `dialog-scrollable` is listed with what its body holds (a menu, a picker, a list that grows with data, a frame); then the one rule in `assets/css/backend.src.css` for every dialog that is not full screen, and the class taken out where it then says nothing. Opened on a sandbox: the three tallest dialogs the census finds and two whose body opens a menu.

- DT3 (S) close-out after DT2: the rule and what the census found to `ui/`, in a file of its own beside `look-sheet-dialogs.md`; a line in `ui/screen-composition-rules.md`; this file deleted.

## What is not covered?
- Drawers: their body scrolls already.
- The dialogs of a site's own pages (Bootstrap 5.3): not seen failing; DT2's census names any it meets.

Related: docs/memory/ui/look-sheet-dialogs.md, docs/memory/ui/pg-ui-adapter.md, docs/memory/ui/settings-modal-layout.md
