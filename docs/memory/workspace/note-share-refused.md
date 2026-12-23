---
name: note-share-refused
description: Sharing a locked note on My Notes: the share rows shut with the reason, a refusal told in the open share window (ask() with run), a locked note put into a shared group
---

## What does a locked note's menu show?
- "Share with a colleague", "Share in a channel" and "Make a channel" come from `shareItems(note)` in `startNotes()` (`assets/js/workspace.js`), for the note's ⋯ menu and the head's Share. Behind the lock (`PGWsNoteLock.behind()`: the note's own lock or a locked group) each is shut with the server's sentence, "A locked note cannot be shared. Unlock it first." (`nlock_no_share`, the words of `ws_note_lock_share_refusal()`).
- A shut row (`shut: <reason>` on a `ctxMenu()` item and on a row of the document head's menu) is dim, `aria-disabled` and has the reason as its hint; it keeps the focus, and a press tells the reason in a notice, since a touch screen shows no hint. The head's menu then gives the focus back to ⋯.

## What happens when the server still refuses?
- The note was locked in another tab: the share window stays open and shows the sentence (`role="alert"`), Share can be pressed again, and the note is read again, so its rows shut.
- `ask(…, { run })`: `run()` answers a promise, or null when there is nothing to send. The question is busy while it runs, closes on success, tells a refusal in itself; closed meanwhile, the refusal comes as a notice.
- Before PR #18166 the window closed first and the refusal was a five-second notice in the corner, which was missed (#18113).

## The other ways?
- A locked note moved or dragged into a shared group goes in but nobody there sees it until it is unlocked; the question says so (it promised the group would see it).
- "Make a channel" keeps its drawer open on a refusal, with a notice. A card's "Send as Word" keeps the card and tells a refusal in a notice; locking a note takes its cards back.

## What checks it?
- `tests/workspace_note_window_test.php`: the rows, `ask()` with `run` in Node. Opened in Chromium at 1440 (light) and 390 px (dark).

Related: docs/memory/workspace/workspace-note-lock-gate.md, docs/memory/workspace/workspace-note-lock-screen.md
