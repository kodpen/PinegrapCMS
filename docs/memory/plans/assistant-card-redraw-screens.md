---
name: assistant-card-redraw-screens
description: Screens of plans/assistant-card-redraw.md in words: the Assistant card's states, header chip, "Sizi bekleyenler" and the four tiles (ASC1), the foot with the allowance left (ASC3)
---

## Where is the picture?
- `ui/dashboard-v2-ai-card-drawing/card.html`; the pin numbers below are its own. Where this file and the sheet differ, the sheet wins.

## ASC1: which states does the card have?
- Ready: one of `ws_talk_assistants()` is on (`ws_talk_assistant_on()`: Pinegrap AI, Claude, a tested model) or an application agent is active (`pg_dashboard_v2_ai_agent_active()`). Else: no assistant. One pure function decides; `ws_claude_ready()` no longer picks the card's shape.
- Ready draws in this order: the digest, "Sizi bekleyenler", the box, the agent note where it applies, the foot. Until ASC2 the box is today's field and job box; until ASC3 there is no foot.
- `pg_dashboard_v2_ai_notice()` with its texts and the `pg-dash-ai-notice*` rules go (board 1, pin 2); so does the pitch, `pg_dashboard_v2_ai_offline()`: the tiles replace it.

## ASC1: what does the header chip say? (pins 1, 5, 18, 25)
- Ready: "{name} · ready", tone good, with the 16 px face (`ws_agent_face_of_key()`) of the digest's writer when it is ready, else the first ready: Pinegrap AI, Claude, models, agents. Under 640 px no face. Not ready: `assistant-card-redraw-not-ready.md`.
- No assistant: "No assistant", no tone, no face.

## ASC1: how is "Sizi bekleyenler" put together? (pins 3, 7, 8)
- Title "Waiting for you · {n}", n = questions + proposals. One list of `PG_DASHBOARD_V2_AI_CHIPS` chips in all: questions first, then proposals, each in today's order; a chip's look, kind and link unchanged.
- Under it one line: "{q} questions, {p} proposals", then " · {m} more in the Workspace" when more wait than are shown. A kind with none is left out of the line.
- Nothing waits: "Nothing is waiting for you." in the ready state; no line in the other.
- `pg_dashboard_v2_ai_chip_parts()` gives this one part; the card's badge counts as today.

## ASC1: what does the state without an assistant hold? (pins 19-21, 24)
- Lead, four tiles, note, with the sheet's texts. Tiles: Pinegrap AI (pill "Comes with your licence"), Model assistant (three provider faces), Claude, Agent.
- Buttons, all `pg-dash-btn-sm`, none filled: "Turn Pinegrap AI on" to `pg_settings_workspace_link('ws-ai')`; "Connect Claude" to `ws-claude`; "Connect a model" and "Connect an agent" to the list's Add window (`ui/settings-assistants-add-window.md`).
- A person who may not open the Workspace settings sees no buttons and no note, but one line: "An administrator turns an assistant on under Site Settings › Assistants and agents."
- While something still waits, "Sizi bekleyenler" is drawn under the note. No digest, no box, no agent note, no foot.
- 2 × 2; one column where the dashboard's container is under 608 px or the screen under 640 px.

## ASC3: what does the foot hold? (pins 12-14, 23)
- Last in the ready state. Faces: every ready one in the chip's order, four at most, 28 px.
- Text: "{n} assistants work" ("1 assistant works"); under it who: "Pinegrap AI, {n} model assistants, {n} agents", Claude by name when connected, and " · Claude is not connected" while it is not.
- Allowance: "Pinegrap AI allowance", "{percent} left" and the bar, from `ws_ai_allowance_figures(pg_ai_quota(), time())`. Drawn only while Pinegrap AI is on, for a person the account menu's licence card is shown to, and while `percent_left` is a number: not known or no daily limit draws nothing. The card reads the kept figure only.
- Button "Assistants and agents" to `pg_settings_workspace_link('ws-agents')`, for who may open the Workspace settings.
- The gallery's line for the card (`gallery.php`): "A daily summary, what waits for you and jobs for the site's assistants".
- Phone: faces and text, the allowance, the button, each on a line.

Related: docs/memory/plans/assistant-card-redraw.md, docs/memory/plans/assistant-card-redraw-job.md, docs/memory/ui/dashboard-v2-ai-card-drawing.md
