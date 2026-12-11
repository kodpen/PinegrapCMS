---
name: drawing-leaves-repo
description: A drawing's folder is deleted once the screen it was made for has landed; where a removed drawing is read (git at 592ad1f18a) and which drawings stay
---

## When does a drawing leave the repo?
- Once every step built from it has landed: the plan's close-out deletes its folder (`plan-step-state.md`). Its memory file stays, with what the drawing settled and the commit that still holds it.
- Why: the pictures were 207 MB of the memory's 237 MB, cloned by every session, and no task reads them once the screen stands. The built screen is the reference then.

## How is a removed drawing read?
- `git show <commit>:docs/memory/<path>` (a picture: `git show … > /tmp/x.jpg`, then open it). A note names the commit beside the path, "in git at `<commit>`".
- The owner's clean-up of 2026-12-11 removed 68 folders (207 MB): they stand in git at `592ad1f18a`.

## Which drawings stay?
- The look sheet's kit (`ui/look-sheet/`): every new drawing builds on `sheet.css` and `boards.css` (`drawing-is-real.md`).
- The Visitors overview's reference pictures (`ui/visitors-screen-look/`, the owner's rule of 2026-11-04 in `ui/panel-screenshots.md`).
- The "Complete with an assistant" box's pictures (`workspace/flows-assist-drawing/`): a change to one of its screens opens its picture first (`workspace/workspace-flows-assist-drawing.md`, the owner's rule of 2026-12-05).
- A drawing with a board not yet built: `ui/email-settings-drawing/` (board C, `ui/look-settings-mailboxes.md`).
- A drawing of an open plan: `plans/pinegrap-ai-icon/`.

Related: docs/memory/workflow/drawing-is-real.md, docs/memory/workflow/screen-follows-drawing.md, docs/memory/workflow/plan-step-state.md
