---
name: application-access-redraw-hunt
description: Second bug hunt of Application Access, after its redraw into windows (2026-12-28): what was opened, which faults were fixed, what read clean
---

## What was the area?
- System tools › Application Access after `application-access-redraw`: the list, New application, an application's window, the connection guides, an agent given to channels, a token renewed, withdrawn, the Logs tab.
- The first hunt, before the redraw: `application-access-hunt.md`.

## Which faults were fixed (#22493)?
- A refused save of the AI agent tab gave its reason only on the page, under the window that opened again: now at the field.
- "Agent in a channel" with a refused agent showed its guide as if the agent were there: step 3 now says it, and the sheet asks for handle and name.
- `<!--<script` in an application's name or description stopped every later script of the screen: the rows go out with `JSON_HEX_TAG`.
- An application name over 100 characters was offered as the agent's name and refused.
- A refused copy of the key pushed it out of its row; "Errors only" with no failed call said that no request was recorded; the Owner fact was empty for a deleted account.

## What read clean?
- The six starting points, a token shown once, the old token's grace after a new secret, a disabled and an expired application, a missing permission, the unsaved-changes question, an agent taken out of a channel and put back, a refused copy on the Connect tab and in step 3, roles 1 to 3, the Workspace switched off, 390 px and dark.
- An agent whose application was deleted stays, with its handle: accepted in `workspace-agent-settings-hunt.md`.

Related: docs/memory/api/application-access-overview.md, docs/memory/api/application-access-hunt.md, docs/memory/workflow/bug-hunt.md
