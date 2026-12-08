---
name: bug-hunt-areas-note-lock-media
description: Bug hunt of the notes lock on My Notes and files drawn in a note (2026-12-08, PR #14431): Unlock with no PIN dialog, no Lock in a group menu, new PIN under every time; fixed
---

## What was read?
- `assets/js/workspace_note_lock.js` (toolbar Lock, its dialogs, Lock / Unlock in menus, the lock pane, the forgotten-PIN code, the time-out), `includes/workspace/note_lock_screen.php`, the screen's hooks in `workspace.js` (`lockCtx()`, `drawLockPane()`, `lockListButton()`), the group folder's menu in `workspace_note_groups.js`.
- The server side it talks to, read only: `note_lock.php` (setup, open, change, time, off, code, unlock proof) and the `ws_note_lock_*` cases of `includes/workspace/actions.php`.
- `includes/workspace/note_media.php`, its use in `ws_render_body()` (`render.php`) and the writing box's twin `mediaLine()` in `workspace_editor.js`.

## What was fixed?
- Unlock in a note's or a group's menu while the lock was closed only showed "Type your PIN to unlock it." as an error: the server refuses with code `note_locked` (`ws_note_lock_unlock_proof()`), the script waited for `pin`. Now both open the PIN dialog (`pure.asksPin()`).
- An own group's ⋯ menu had no Lock / Unlock and no Share the group: `groupMenu()` in `workspace_note_groups.js` never read the `groupMenuExtra` the screen hands over, although the set-up toast says "Lock a note or a group from its menu". Now its items stand before Delete.
- Under "every time", a new PIN set with the e-mailed code from a note's lock pane opened the lock for the list only (note 0), so the note asked for the new PIN at once. The pane now opens that note with the new PIN (`pure.openAfterNewPin()`).
- A PIN dialog (unlock, Change PIN, Change the time, Turn off) refused with a pause said the server's fixed "Try again in 15 minutes"; it now says the minutes left, as the pane does (`reason()`).

## What read clean?
- PIN shape, the time-out watch (`expired()`, Lock now saving first), the pane's Open and Forgot your PIN?, list marks, `note_locked` answers drawing the pane, the strings in `ws_note_lock_js_strings()`.
- The media line rule (host, folder, query, hidden names, encoded slash), escaping in `ws_note_media_html()`, the code-fence order in `ws_render_body()`, the JS twin.

## What was left, and why?
- `ws_note_media_files()` asks the database for the first 200 distinct names of a text; a note linking more than 200 files on lines of their own shows the rest as links. Rare, and not reachable by a unit test without a database.
- The time-out does not shut a list opened for a locked group while no note is open; the server's own time ends it on the next list load.
