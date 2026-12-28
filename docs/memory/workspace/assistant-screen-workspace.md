---
name: assistant-screen-workspace
description: "Watch my screen" on the Workspace: the shared switch file, what of a channel is told, what direct messages, inspected channels and locked notes keep back, an assistant that is shown no pictures
module: assistant_panel
---

## What is it?
- The panel's eye button, its menu, the pill and `look_at_screen` work in the Assistant column on the Workspace too. One switch for both (`assistant-screen-view-switch.md`): same session key, same stamp and time.
- The parts stand in `assets/js/pg_assistant_watch_switch.js` (`pgAssistantWatchSwitch.attach(opts)`, bundle `pg_assistant.min.js`); a column gives its own text, fields and words. A new column attaches it and never copies it.
- The server takes a text or picture from the places `ws_talk_screen_place()` names: the panel and the Workspace.

## What of a channel is told?
- The messages in view, one a line: `Message: <sender and time>: <words>`, at most 1,000 characters each (`pgAssistantWatch.told.message()`). One that follows another of the same sender takes the name from the one above. A message scrolled out of the list, and the bar of buttons over it, is not told.
- It is the person's own window, so only what they may read; it goes into their own talk alone (`ws_talk_read_refused()`), never into a channel's answer.

## What is kept back?
- Rule: a direct message, a private channel opened for inspection and a note behind its owner's lock are in neither the text nor the picture, open on the screen or not.
- `workspace.js` marks the centre or the note `data-pg-secret` (`centreFor(node, channel)`, `unwatched()`, `PGWsNoteLock.behind()`), the list's excerpt of a locked note too; a bell row and a line of the search window that carry a direct message's words are marked by `ws_unwatched_channel()` (`unwatched` in their data), so a new place that draws such words asks it. The reader leaves a marked part out and the picture covers it.
- While such a thing is on the screen the column says so in one line (`data-pg-unwatched`): `screen` (a direct message or an inspected channel in the centre) turns the pill into "This screen is not being watched", and only `(this screen is not read)` goes, with no fields or picture.
- `part` (a locked note, its excerpt in the list, a discussion beside the centre) keeps the pill and adds "A part of this screen is not being watched.". It goes when the thing leaves; a watcher runs only while the switch is on.
- Tried in a browser (2026-12-27): text and picture for all three, and for typed secret fields on the Workspace.
- A new Workspace screen that shows such a thing gives its part both marks with `unwatched(node, on, 'screen' or 'part')`.

## What is not there?
- Filling fields: the Workspace sends no fields, so `fill_screen` has none to write.

## What does an assistant that is not shown the picture get?
- The text alone, on every screen. "Also as a picture" is disabled and the menu says "This assistant is not shown the screen as a picture: only its text is read." (`assistants[].sees_screen` of `assistant_talk_open`). Choosing such an assistant ends a running sharing.
- Claude is one of them: its route answers the screen's text alone (`assistant-screen-look.md`). `assistants[].pictures` is another thing: the pictures a line carries, which Claude reads.

Tests: `tests/assistant_screen_workspace_test.php`.

Related: docs/memory/workspace/assistant-screen-view.md, docs/memory/workspace/assistant-screen-picture.md, docs/memory/workspace/direct-messages.md, docs/memory/workspace/workspace-note-lock-readers.md
