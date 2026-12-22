---
name: select-commit-on-pick
description: Selects that save, ask or move focus on change (AI tone, list quick edit, Edit Comment Publish) wait for a keyboard pick; the AI panel gives focus back after a request
---

## Why can an arrow key not save a select?
- In Chrome/Edge on Windows and Linux and in Firefox, an arrow key on a closed select changes its value and fires `change` at once, on every step. A select that saves on change then saved every value on the way.
- The Translations screen's engine select had the same fault: each step saved the engine and could wipe the fallback. Since TS4 (#12193) no select there saves on its pick: the dialog "Automation for <language>" saves with its button (`translations-screen-automation.md`).
- "Write with AI" tone select (`assets/js/pg_ai_write.js`): each step asked again and took a draft from the day's quota.

## How do they commit now?
- A navigation keydown (arrows, Home, End, PageUp, PageDown) sets a flag; a `change` after it is held, and the pick is committed on Enter or `blur`. A `pointerdown` clears the flag, so a pointer pick commits at once as before.
- A commit does nothing when the value equals the saved one: `askedTone` (the tone of the last request, set in `begin()`) for the tone.
- `tests/select_commit_test.php` pins the listeners.
- List quick edit (`backend.src.js`, #3477): a choice-list cell saved and closed on each arrow step once its list was closed (after Escape dismissed the `showPicker()` list, or with no picker). The flag is `state.keyed`; Alt+Arrow, F4 and Space clear it, so a pick in the opened list still saves at once. Enter, Tab, Ctrl+S and blur commit; Escape cancels. One step could take a product off sale or mark an order Exported.
- Edit Comment Publish (`init_edit_comment_publish()`, #3477): an arrow step onto At a Scheduled Time moved focus to the date box and opened its calendar. Change still shows or hides `#publish_schedule`, but focus moves only without the flag; Enter with the schedule chosen moves it there.

## Where does focus go while the AI panel asks?
- `setBusy(panel, true)` disables the tone and "Try again", which drops focus to the page. It remembers the control inside the panel that had focus and `setBusy(panel, false)` focuses it again, unless focus moved elsewhere meanwhile or the panel was closed.

## Where does focus go after a switch that posts on change?
- Back to the switch. Cloudflare Tools redirects with `?focus=<switch id>` and draws that switch `autofocus`. Site Log's Show Error Logs switch (`view_log.php`, administrators only) does the same: a POST with neither Delete button redirects with `?focus=error_log_toggle` and the switch prints `autofocus`. Before, focus fell to the page top after every toggle. Pinned by `tests/developer_lock_hint_test.php`.

## Related
- Cloudflare Tools switches submit on change too; Ctrl+S is kept off them with `disable_shortcut` (`panel-save-shortcut.md`).
- Filter lists that send their form (a `select` whose `onchange` submits: `pg_filter_select()`, Orders Status and Type, Products shown, Contacts Group): one listener in `backend.src.js` (`filterKeys()`), nothing to add on a screen.
- There a key's change waits for Enter or leaving the list, Escape puts the first choice back, a pointer pick goes at once; the list has the focus again after the reload (`sessionStorage` `pg.filter.focus`). Not on a Mac, where the arrow opens the list.
- Before, the first arrow step reloaded the screen, so only the neighbouring choice could be reached.
