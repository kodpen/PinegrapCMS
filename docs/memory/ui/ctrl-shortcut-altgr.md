---
name: ctrl-shortcut-altgr
description: The panel's Ctrl (Cmd) shortcuts read their letter through window.pgCtrlShortcut() (backend.src.js): Ctrl+Alt and an AltGraph key are typing, not a shortcut (Turkish Q AltGr+Q is "@")
---

## Why does AltGr matter to the shortcuts?
- Windows reports AltGr as Ctrl+Alt. On a Turkish Q keyboard AltGr types `@` (Q), `€` (E), `#`, `$`, `{`, `[`, `]`, `}`, `\`, `|`, `~`.
- The window handler for Ctrl+D/E/G/Q/S read the letter from the key code with no Alt check: AltGr+Q in any panel field opened the notifications drawer and the `@` never arrived (an e-mail address could not be typed).

## How is a shortcut's letter read now?
- `window.pgCtrlShortcut(event)` (top of `backend.src.js`, DOM or jQuery event): `''` without Ctrl or Cmd, with Alt, or when `getModifierState('AltGraph')`; else the key code's letter in lower case.
- The Ctrl+D/E/G/Q/S handler switches on it; the panel's Ctrl+K needs it non-empty beside `e.key` 'k'. Pinned by `tests/panel_ctrl_shortcut_altgr_test.php`.
- Handlers that compare `event.key` with a letter are safe: AltGr gives the typed character as the key. The Workspace's Ctrl+K already left Alt alone.

## What is still open?
- The site pages' toolbar handler in `frontend.src.js` (Ctrl+D/E/G…, hand-patched `frontend.min.js`) reads the key code the same way; outside the panel; named in the closing message of the keyboard hunt (2026-12-02, `workflow/bug-hunt-areas-keyboard.md`).

Related: docs/memory/ui/notifications-menu.md, docs/memory/ui/panel-save-shortcut.md
