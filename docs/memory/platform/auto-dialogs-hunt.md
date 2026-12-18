---
name: auto-dialogs-hunt
description: Bug hunt of Auto Dialogs (list, Create, Edit, the site's pick, open and close): what was fixed, what read clean, what was left
module: auto_dialogs
---

## What was fixed?
- A bar or corner pop-up opening after its delay took the focus from the field the visitor typed in; the next space pressed its close button. `open_dialog()` gives it back to the element that held it (not the body) after `show()`; a centred dialog keeps it. Escape closes a bar or card while the focus is in it.
- A pop-up set to open at a share scrolled opened after a second on a page whose images gave it its length: the script measured it before they loaded. `when_scrolled()` measures again a second after the load (`auto-dialog-open-settings.md`).
- `?preview_auto_dialog[]=` failed the page with a TypeError under PHP 8; `pg_auto_dialog_preview_id()` reads the id.
- Tests: `tests/auto_dialog_preview_test.php`, `tests/auto_dialog_script_test.php` (both scripts).

## What read clean?
- Create and Edit: CSRF on both posts, the manager gate, the id gate, prefill after a failed save (the form posts to its own `?id=`), the checks of every field, delete with its confirm, the shared save's column order.
- The list: escaped cells, the preview link, the Enabled filter, the counts.
- The page: the preview gate (role < 3), the rows in the script's JSON, Edit mode, the cart rule, the templates of designed pop-ups.
- The script: consent wait, the cookie or sessionStorage memory, frequency, delay from the visit start, leaving, Escape and backdrop, the counts beacon.

## What was left?
- A centred dialog showing an address has no accessible name (no title is passed to `open_dialog()`; the row's name is not printed). Not changed: the title would show in the bar.
