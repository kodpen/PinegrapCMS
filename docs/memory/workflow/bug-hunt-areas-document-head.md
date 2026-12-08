---
name: bug-hunt-areas-document-head
description: Hunt of document-head (bug-hunt-areas-10, 2026-11-29, #12485): pg_doc_head.js and what each window passes it; what it fixed, what read clean
---

## What was the area?
- `document-head` of `bug-hunt-areas-10.md` (DH1 to DH6): `assets/js/pg_doc_head.js` and the options, events, rename, keyboard and escaping each caller gives it: My Notes, a channel note's Edit window, a Data table (`pg_wtable_head.js`), the Artifact Canvas, the file window, Quick Look, a channel's Preview. The screen hunts: `bug-hunt-document-head-notes.md`, `bug-hunt-areas-screen-document-head-files.md`.

## What did it fix? (PR #12485)
- A note opened days after its last save read "Saved · 09:12" as today: `DH.ago()` now puts the date before the clock time on an earlier day, and the year when not this one.
- Quick Look on a phone gave the focus to Close, which the head hides under 640 px: it stayed on the listing behind. `focusQuickLookClose()` focuses the head's Back there.
- A key on a row of the head's open menu reached the window behind: on the phone's ⋯ the canvas took Delete as "remove the selected layer" and the arrows as a nudge. The menu stops a row's keys, Tab aside.
- Tab out of the open menu left it open over the window; it closes once the focus has left it (the phone's slot inside it keeps it open).
- Enter in an input method's composition saved a half-typed name; the rename field waits for it now.
- The rename field had no length limit: a Data table renamed past 120 characters was refused only after the page came back. `nameMax` carries the window's limit (Data table, channel note).

## What read clean?
- Every text goes in by `textContent` or a property; only the Design examples' `slotHtml` (the server's own markup) uses `innerHTML`.
- Each window destroys its head before drawing it again or once closed, so the 30 s timer and the outside-press listener do not stay behind; the slot moved into the phone's menu goes back on close and on destroy.
- Close on the phone (drawn as Back) reaches each window's own asking: no caller reads `close.onClick`'s argument.

## What was left?
- My Notes' head (`workspace.js`) got no `nameMax` here: the file was in an open PR. #14386 gave it the title's 200.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-10.md, docs/memory/ui/document-head-part.md
