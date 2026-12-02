---
name: bug-hunt-areas-keyboard
description: Bug hunt of the panel by keyboard (2026-12-02): shortcuts, menus, dialogs, list rows, focus rings on a sandbox at 1440 and 390 px; four faults fixed, what read clean, what was left
---

## Which area was hunted?
- The panel from the keyboard only: the header shortcuts (Ctrl+K, Ctrl+Q, Ctrl+D, Ctrl+S, `?`, F1), menus by arrow keys, dialogs and drawers (open, Esc, focus back), the skip link, list rows, Site Settings, the Workspace (Ctrl+K palette, Ctrl+/ sheet, message rows, Shift+F10 menu), the product edit screen's rich text editor.
- Sandbox (`setup_sandbox.sh`), Playwright in Chromium: Tab walked on Dashboard, Pages, Products, Orders, Contacts, product edit, Site Settings (page and dialog) and the Workspace at 1440 and 390 px, light and dark; each focused control's ring measured, gaps shot.

## What did the hunt's PR fix?
- Arrow keys, Home and End did nothing in every panel menu built as `ul.menu > li > .menu-item`; Home/End on an open toggle threw (`ui/menu-list-items-arrow-keys.md`).
- AltGr+Q (`@` on Turkish Q, Windows) opened the notifications drawer and the `@` was lost in every panel field (`ui/ctrl-shortcut-altgr.md`).
- Enter on a list row's Preview link, e-mail link, SEO score or button opened the row's edit screen; Space on a control selected the row; Ctrl+A in a field selected rows (`ui/list-row-keys.md`).
- Tab into the rich text editor's writing area showed no focus ring (`ui/screen-focus-rings.md`).

## What read clean?
- Header: Site Settings, quick note, notifications and the account menu open from Enter, close on Esc with focus back on their button; Ctrl+K opens and closes the search box; `?` opens the shortcut sheet; the phone drawer is inert while shut and Esc gives focus back.
- The skip link shows on focus and moves the next Tab into the main content. The Site Settings dialog keeps Tab inside, starts in the pane, its rail and Close reachable; Ctrl+S saves the open category, Ctrl+S on the product screen presses its save.
- Every focused control on the walked screens had a ring (`form-ghost` fields and picture fields draw it on their wrapper).
- Workspace: Ctrl+K opens its own palette, Esc (second press after typing) closes it with focus back; message rows move by arrows; Shift+F10 menu and Esc.

## What was left?
- `pgConfirm()` focuses its confirm button, so Return confirms a delete at once; `ui/dialog-focus-on-open.md` keeps buttons out of first focus for that reason, but the file manager's bin confirm relies on Return confirming (`ui/explorer-bin-confirm-word.md`). A behaviour question for the architect.
- `frontend.src.js` (site pages' toolbar) reads Ctrl letters from the key code like the panel did: AltGr+E (`€`) toggles edit mode there. Outside the panel area; `frontend.min.js` is hand-patched.
- A dialog opened at page load (the dashboard's "What is this site for?") needs a key press before Esc closes it: Chromium's rule for dialogs shown without a user action, not the panel's.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-accessibility-view.md
