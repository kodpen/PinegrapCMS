---
name: form-keeper
description: assets/js/pg_form_keeper.js, the one keeper of typed work in posted panel forms: the leave question, Save asking session_state.php first, one send per save, guarded drawers, how a screen joins
---

## What does it do on every panel screen?
- Leaving (menu link, search, Back, reload, closing the tab) asks with the browser's own question while a posted form differs from what it was before the person's first key or press. Values scripts filled in by then, search boxes, unnamed fields, the form token and a password nobody typed do not count.
- After a refused save the form that was sent, and no other (`form-keeper-refused-form.md`), counts as unsaved, on the same screen with its error or on the way back from the error page; after a save nothing asks.
- "Refused" is read from an error box on the page that has text and is not put away (`tellsError()`, `form-keeper-saved-mark.md`).
- Save of a changed form asks `session_state.php` first. Signed in: the form is posted. The same person signed in again: the form token is renewed (`pgPanelToken.renew()`) and the form is posted. Signed out, somebody else signed in, no connection, or a 503 (database away): nothing is sent, every field stays, and "Not saved yet" says why ("Sign in in a new tab" / "Try again" / "Back to the form"). No answer within 6 s: the form is posted.
- A second Save of the same form is held for 30 s, not only the 3 s of `button-busy-state.md`: on a slow server a second press made a second record.
- That hold is for typed work, whichever button sends it. A form nobody had changed is held for the same button only (`holds()`): in Backup Manager, Download of one backup swallowed the Download of another, and Delete, for 30 s (#21221).
- Once the file of such a form begins, the same button is free too, of the 3 s guard as well (`pgSubmitGuardForget()`): the leaving bar sees the `pg_download` cookie and sends `pg:file-came`. Typed work stays held, as a download in another tab leaves the same cookie (#21334).
- Ticked rows count as typed work (the list's `selection` field), so a posted button of such a form whose answer is a file carries `data-pg-file` (Orders, Download ZPL Labels).

## Which forms take part?
- `method="post"` with a submit button, visible, outside `#pg_settings_modal` (it tracks its own panes; `pgSettingsModal.unsaved()` joins the same leave question).
- A form a screen's own script takes over (submit prevented) counts as saved unless a field is marked `is-invalid` / `aria-invalid`; typing makes it unsaved again.

## How does a screen with its own save join?
- `pgFormKeeper.saved(form)` once stored; `pgFormKeeper.maySend(retry)` before its request (true: send), with `know()` when the person comes to it, as Site Settings does.
- A drawer or dialog whose button saves it: `pgFormKeeper.guardWindow(node, { ui, ask, when })`; before the screen closes it itself, `windowDone(node)`. It counts text boxes the person typed in that are still in the window, but for those of a posted form just sent (before, Change type in a Data table's Columns drawer asked "leave the page?" on its own send).
- A panel drawer whose button empties it calls it too (Queue's, a programme's Override note); one that keeps its fields needs none.
- The Workspace: `offcanvas()` in `workspace.js` guards the ids in `OFFCANVAS_FORMS`, `hideOffcanvas()` calls `windowDone()`. A new form drawer goes into that list.

## Why does the form not go through requestSubmit() again?
- The screen's submit handlers have run once; a second event would run them (and their questions) again. The form is posted with `form.submit()` and the pressed button's name, value and address. The keeper stops single screens' `beforeunload` for it.

## Why are the sentences in session_state.php?
- They are read when the page opens, so they are there when the connection is not.

Tests: `tests/form_keeper_test.php`.

Related: docs/memory/ui/form-keeper-refused-form.md, docs/memory/ui/unsaved-changes-guard.md, docs/memory/ui/panel-unsaved-work-hunt.md, docs/memory/ui/panel-bfcache.md
