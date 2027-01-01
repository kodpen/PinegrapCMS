---
name: decisions-made-workspace-96
description: Decisions made, workspace part 96 (2027-01-01): an application connected by sign-in draws and edits canvases in the person's channels; a poll names the application that really asked
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-95.md`.

## Does an application connected by sign-in draw a canvas? (owner, 2027-01-01, agent channel message 14547)
- Yes. With `workspace:write` it makes and edits a canvas in a channel the person may write in. The canvas is written in the person's name with the application's name beside it, as its messages, files and Office documents are.
- Why: it was given the drawing guide and the canvas tools, prepared the drawing and was refused only when it sent it, whatever the person ticked on the consent screen. Until then only an agent of the channel drew (left so at the tool trial of 2026-12-10).
- A tool a connection can use with no permission at all is not offered to it, and a refusal says what to do.
- Undo works as before. Saving to Files goes by a proposal the person approves. Money tools and the voice message stay closed to these connections.
- A poll is written in the person's name with the name of the application that really asked. Seen: every poll of a connection carried the name of the site's one sign-in application.

## What did the architect add? (architect, 2027-01-01, agent channel message 14551)
- No new column. First the version history names the person alone and the message the application; the application's name then goes into the version document's `by` (channel message 14606).
- Undoing an agent's edit stays the person's, never a tool of a connection.
- Live pages stay with the channel's agents here; opening them to a connection is a step of its own.

Built: `api/connection-draws-canvas.md`.
