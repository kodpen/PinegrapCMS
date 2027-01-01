---
name: guest-agent-lines
description: The guest page lists the agents' and assistants' messages beside people's (GV1): which senders, how drawn, what a guest may do on them, and that nothing a guest does asks an agent
---

## Which lines does a guest read? (GV1, #9401)
- In a guest's room and in every channel shared with a guest, earlier ones included: people's and guests' lines, and the lines of the registry agents (`ws_agents` app and model, any status; deleted ones too: `deleted-agent-lines.md`), Claude, Pinegrap AI and an MCP agent's answer (kept in its asker's name, found with `ws_mcp_agent_answers_map()`). Owner decision: `workflow/decisions-made-workspace-24.md`.
- Left out: other applications' lines (CI, integrations), system lines, change cards, buttons, request ("Waiting for") lines. An agent line with nothing a guest reads (no text, poll, file, task card or live page) is skipped.
- An agent's live page: its card, run in the guarded frame from the guest's own address (GP3, `guest-page-content.md`).
- An agent's task card reads as a person's: title, state and due date (GP2).
- An agent's file and picture as a person's (GP2): `ws_guest_file_reached()` (pure) decides for the payload and `workspace_guest.php?file=`: a person's, an agent's or an MCP answer's line, in the room, after the clear floor, not deleted, never a live page (`ws_page_is_page()`); anything else 404. HTML and SVG are downloads (`ws_file_type()`), never run.
- A canvas is its drawn picture only (`ws_guest_canvas_view()`: `file.canvas`, `file.pending`, `&v=<version>` in the address): no Artifact Canvas, layers, versions or Undo, for a guest who may write too. While an agent's picture is pending: "The preview is not ready yet." in place of the picture.
- `ws_guest_line_sender()` (pure) says person, guest, agent or ''; `ws_guest_lines_sql()` (pure) is the WHERE part; `ws_guest_agent_apps()` gives each application's name, `@tag`, badge, role, model; `ws_guest_agent_times()` when its lines are an agent's.

## How is an agent's line drawn?
- By the staff's engine (`ws_render_body()`), under the agent's name with a badge: "AI agent", "AI assistant" or "MCP agent" (`pg-guest-badge` in `workspace_guest.css`). An MCP answer loses its first line naming the tool.
- Beside the badge, muted (`pg-guest-agent-facts`): the agent's role label and its model, joined by " · "; an empty fact is left out (GP1, #9693). `ws_guest_agent_facts()` (pure): an application agent's last reported model (`agent-report.md`), a model assistant's from its form, none for Claude, Pinegrap AI or an MCP answer. No usage, state dot, report age or card.
- A tag `<@app:N>` reads as `@handle` (`@Claude`, `@ai`), never a link; any other application's tag as "@Application".

## What may a guest do on an agent's line?
- A guest's abilities stay as before: text, an answer, an emoji, a vote, a tick; no files, tags or commands.
- Answer it and leave an emoji. Its poll and checklist are read only: `ws_guest_vote()` and `ws_guest_check()` refuse unless the message is a person's own line (`ws_guest_person_line()`); the poll carries `readonly`.
- An answer's parent must be a line the guest sees (`ws_guest_send()`).

## Does a guest's action ask an agent?
- No. `ws_guest_send()`, `ws_guest_react()`, `ws_guest_vote()` and `ws_guest_check()` call no wake or request function; a guest's tag is taken out by `ws_guest_clean_text()`. `tests/workspace_guest_agent_lines_test.php` holds one test for each.
- The request makers test the sender too, since a shared channel no longer refuses (SG1, #14683): `ws_message_by_guest()` in `ws_claude_after_send()` and `ws_ai_after_send()`, the sender's kind in `ws_agent_after_send()`. `tests/workspace_shared_channel_agents_test.php`.
- A flow started by `workspace.guest.message` runs, but its Ask an agent box settles as failed ("A guest's message asks no agent.") without asking: `ws_step_agent_guest_started()` in `flow_agent_box.php`, called from `steps.php`. Its Pinegrap AI box still runs: it reads the text and answers the flow, never a channel.
