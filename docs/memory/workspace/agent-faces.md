---
name: agent-faces
description: How the Workspace draws an agent's or assistant's face: a hexagon, its uploaded picture clipped, else its provider's mark, else the chip; which function names the file, Pinegrap AI's own picture
---

## Who decides which picture stands for an agent in the Workspace?
- The server: `ws_agent_face($agent, $size)` in `includes/workspace/agent_faces.php`. Its uploaded picture, else for a model assistant its provider's mark, else the chip (`pg_agent_mark_file()`, `ui/agent-marks-files.md`). JavaScript draws the address it is given and holds no rule.
- By a delegation key (`ai`, `claude`, `agent:<id>`): `ws_agent_face_of_key()`; by an application's registry rows: `ws_agent_face_of_app()`; a task's or a proposal's assistant: `ws_assistant_face()` (delegation.php).

## What does an answer carry for it?
- `avatar` + `avatar_kind`: `agent` = its own picture, cut to the hexagon by a CSS mask; `mark` = a hexagon file, shown as it is; `ai: true` and no kind = Pinegrap AI's own picture, whole.
- Rows that already had an `avatar` of another meaning carry the three under `face`.
- A field list that copies a sender by hand must copy `ai` too, else Pinegrap AI is drawn round (the guest page did).
- The Activity API leaves `face` out.

## Which classes draw it?
- `ws-agent-face` with `ws-agent-face-picture`, `-mark` or `-ai`, on the panel's `.avatar`; a bare `<img>` of an own picture gets `ws-hexagon-cut`. Styles in `backend.src.css`, and again in `workspace_guest.css` for the guest page.
- `border-width: 0`, not a transparent border: forced colours draw a transparent border as a square frame.
- `alt=""` beside the name; a face that stands alone has the agent's name.

## Which size asks for which file?
- 34 px and below the plain cut, so lists, messages and mentions share one file a mark and the browser asks once. The agent card asks at `WS_AGENT_FACE_CARD` (56) and gets the cut with the facet.

## Who has no hexagon?
- An MCP server whose tools Pinegrap AI uses keeps its letters (`workspace/workspace-mcp-agent-identity.md`); one that is an agent itself has the chip (`ws_mcp_agent_face()`). An application that is not in the agent registry its initials; an application's proposal shows the chip.
- A board card held by Claude or Pinegrap AI keeps its icon; one held by a registry agent has its hexagon.

## Which test holds this?
- `tests/workspace_agent_faces_test.php`: the server's choice, and both face builders (panel and guest): no person in a hexagon, no agent in a circle. A test that loads `agent_shown.php` needs `SOFTWARE_DIRECTORY` defined.
