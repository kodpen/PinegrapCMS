---
name: ctrl-shortcut-altgr
description: Ctrl (Cmd) shortcuts of the panel (window.pgCtrlShortcut(), backend.src.js) and the site toolbar (software_ctrl_shortcut(), frontend.src.js): Ctrl+Alt and AltGraph are typing
---

## Why does AltGr matter to the shortcuts?
- Windows reports AltGr as Ctrl+Alt. On a Turkish Q keyboard AltGr types `@` (Q), `€` (E), `#`, `$`, `{`, `[`, `]`, `}`, `\`, `|`, `~`.
- The window handler for Ctrl+D/E/G/Q/S read the letter from the key code with no Alt check: AltGr+Q in any panel field opened the notifications drawer and the `@` never arrived (an e-mail address could not be typed).

## How is a shortcut's letter read now?
- `window.pgCtrlShortcut(event)` (top of `backend.src.js`, DOM or jQuery event): `''` without Ctrl or Cmd, with Alt, or when `getModifierState('AltGraph')`; else the key code's letter in lower case.
- The Ctrl+D/E/G/Q/S handler switches on it; the panel's Ctrl+K needs it non-empty beside `e.key` 'k'. Pinned by `tests/panel_ctrl_shortcut_altgr_test.php`.
- Handlers that compare `event.key` with a letter are safe: AltGr gives the typed character as the key. The Workspace's Ctrl+K already left Alt alone.

## And the site pages' toolbar?
- Same rule: its Ctrl+D/E/G/S handler in `frontend.src.js` (and the hand-patched `frontend.min.js`) switches on `software_ctrl_shortcut(event)`, the site's twin of `pgCtrlShortcut()`: site pages do not load `backend.src.js`. AltGr+E (`€`) toggled edit mode before (#12935; keyboard hunt, `workflow/bug-hunt-areas-keyboard.md`). Pinned by `tests/site_toolbar_ctrl_shortcut_altgr_test.php`, both files run under Node.

Related: docs/memory/ui/notifications-menu.md, docs/memory/ui/panel-save-shortcut.md
