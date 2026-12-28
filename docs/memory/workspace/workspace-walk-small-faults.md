---
name: workspace-walk-small-faults
description: Eight small Workspace faults (2026-12-25): notes PIN dialog, a long channel link, New customer texts, Trello card count, two mailbox messages, an empty canvas, a cut tile
---

## Which faults did the walk find, and what holds now?
All in #20947, seen at 1440 and 390 px in Turkish and English.
- Notes, "Set the PIN" with two different PINs closed the window (#20916): a second `kit.ask()` on the dialog while its first closing ran was closed with it. `form()` in `workspace_note_lock.js` sends inside `options.run`, so a refusal stays in the open dialog, and it answers after `kit.askClosed()`, so the question about a note's shares can follow.
- A note's link to a channel with a long one-word name gave the page a sideways scroll at 390 px (#20922): `.ws-nb-info-part` breaks the word (`overflow-wrap: anywhere`).
- The "New customer" template named a "Tasks tab" (#20918): a channel shows "Board" (Turkish "Pano"), so its texts do. Channels made before keep their text.
- The Trello preview's count included archived cards while its lists do not (#20924): it says "3 cards (1 archived)". The API's `cards` still counts them all, beside `archived`.
- Add a mailbox, nobody chosen (#20925): the message stood in the first person's row. Each check box names `<prefix>room_people_said` under "People" with `data-pg-feedback-in` (`ui/row-end-switch-feedback.md`).
- An .eml file for a mailbox kept in no channel was "brought into its channel" (#20926): `ws_mail_ingest_message($result, $box)` says the mailbox.
- "Send the canvas" on an untouched new canvas closed the editor without a word (#20927): `M.saveUnchanged()` in `pg_image_editor_model.js` decides what a save of an unchanged document does; an empty new canvas stays open and says so, in a note too.
- The canvas tile "Transparent" was cut in the word (#20928): it needs 65 px, a quarter of the row gives 63. `.pgie-kinds4` columns are `minmax(min-content, 1fr)` and the name's `overflow` is `visible`; with `hidden` the column does not grow.

## What looked like a fault and is none?
- In Site Settings a choice clicked and left for another field within a few milliseconds goes back: the guard against password managers takes it for a fill. A script meets it (150 ms between clicks is enough), a person does not.

Related: docs/memory/workspace/workspace-note-lock-screen.md, docs/memory/workspace/mail-room.md, docs/memory/workspace/workspace-board-import-trello.md
