---
name: workspace-phone-keyboard
description: What stands above a phone's keyboard in the panel and the Workspace and by which value (--ws-kb, --ws-kb-top, .ws-kb-up, .ws-kb-low): drawers, dialogs, sheets, the board's column menu, the call card, the emoji list
---

## Which value tells of the keyboard?
- `keyboardRoom()` (pure), over `toastHidden()`, is the one measure. `assets/js/workspace.js` tells it on the Workspace's pages and `tellKeyboard()` in `assets/js/pg_ui.js` on every panel screen; the two functions are kept word for word the same (pinned), so on a Workspace page both write the same values. It sets on `<html>`: `--ws-kb` (px the keyboard hides at the foot), `--ws-kb-top` (px the browser moved the head out of sight), `.ws-kb-up` while it hides something, `.ws-kb-low` while under 240 px are left on a touch screen.
- A new sheet or card at the window's foot reads `var(--ws-kb, 0px)` in `backend.src.css`; it gets no script and no second variable. A box a script places asks `seenWindow()`.
- Where the browser shortens the window itself (Firefox, some Android views) `--ws-kb` is 0 and what stands at the foot moves by itself.
- Pinch-zoomed in: as without a keyboard. On a tablet a strip under 120 px is a plugged-in keyboard's shortcut bar and counts as nothing.

## What stands above it?
- Every drawer and dialog of the panel, not only the Workspace's: with `workspace.js` alone telling, Save and Cancel of a Store, Queue or report drawer lay under the keyboard (at 772-835 px with 508 px seen).
- Every drawer and its foot (New poll, the task drawer and its note box), sheets from the bottom, modal dialogs, New task, a task value's picker, the label and cover sheet (`.ws-fl-box`), the board's column menu (`.ws-cb-sheet-layer`), the call card (`.ws-call`), a menu or box of `ctxMenu()` / `floatBox()`.
- Before #21572 these stood under the keyboard; New task and the value pickers had a variable of their own (`--ws-tr-kb`).
- `.ws-kb-low` (a phone on its side): head and foot would take all the room, so the drawer or dialog scrolls whole and its buttons are scrolled to.

## How is the field kept in sight?
- `seeField()` scrolls the focused field (in a formatted box the line with the caret) into its drawer's, dialog's or sheet's sight when the window gets shorter on a touch screen; a page moved by a finger scrolls nothing. The focus and the order in the page do not change.

## Why did the emoji list opened from a message close?
- Its search opens the keyboard, the conversation scrolls to its end, and a scroll or resize closed every box that follows no button. `ctxOwnField()`: on a touch screen a box with a field of its own is moved instead; turning the phone still closes it, and with a mouse nothing changed.

## What is still measured by the window?
- Data table cells' record list (`placeUnder()`, `workspace_wtable_grid.js`), the editor's own floating bar, link box and / list (`workspace_editor.js`), and on a tablet the column menu hung under "⋯" (its name field is at the top and seen).

## What was checked?
- Chromium with an imitated visual viewport (2026-12-26): 390 x 844, 375 x 667, 844 x 390, 820 x 1180. The call card with drawn tiles, not a real call. Never a real phone.

Related: docs/memory/ui/notice-never-covers-controls.md, docs/memory/workspace/workspace-composer-menu-follow.md, docs/memory/workspace/workspace-task-new-form.md
