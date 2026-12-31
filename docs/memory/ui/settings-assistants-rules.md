---
name: settings-assistants-rules
description: Site Settings › Assistants and agents, start file: the rules every part of the pane keeps (one list, one "+ Add", keys in Connections, what is never widened by itself) and which file holds which part
---

## Why is the pane arranged this way?
- Owner (2026-12-28): several areas did the same thing in different ways, assistants were added under agents and given permissions elsewhere, and the Site keeper was not found. One place and one name a thing (`workflow/decisions-made-product-452.md`).

## What does every part keep?
- The pane has one purpose line: "Who works on the site, what they may do and what runs by itself."
- One button adds ("+ Add"), one drawer an assistant, one "Try" in its foot, one window for its permissions. A new part joins the list and the groups; it brings no second way.
- Keys and addresses live in Connections: a row leads there and the way back opens the same place with nothing lost (`ui/settings-crossings-rule.md`). Typed in the pane are only the address of Azure OpenAI and Alibaba Cloud, and the address and key of a custom provider, which stay on the assistant (`api/ai-connections.md`).
- One application an agent; none is saved without one.
- A missing permission is named and offered where it is met, never given by itself.
- What may be done without asking is a product's "on sale" and an offer's status alone, off at the start.
- What an agent may do by itself in a channel is the channel manager's choice, not a setting here. "May use assistants" is one switch a person; the two deletion switches stand in Accounts and sign-in.
- A list shows five rows, then "Show all N"; a part has one line of help; the settings window's Save is the one filled button outside drawers.
- A moved row keeps its old address: `pgset-ws-*`, `pgset-ws-agent-<id>` and the posted names go on working (`pg_settings_legacy_anchors()`).
- No read is made once an agent, a request or a server: a row's facts are read together for all.

## Why does nothing hold back an assistant that was not tried?
- Architect (2026-12-29): "Try" is no gate. A new assistant is in no channel until somebody adds it, and the step says so. A record of a passed try would need a store, would shut out the assistants of today and prove nothing of the next day.

## Which file holds what?
- The groups and their rows: `ui/settings-assistants-groups.md`. The list: `ui/settings-assistants-list.md`, its cut `ui/settings-assistants-long-lists.md`. Adding: `ui/settings-assistants-add-window.md`.
- Permissions: the row `ui/settings-assistants-permissions.md`, the window `ui/settings-assistants-permission-window.md`. Do not touch: `workspace/workspace-flows-assist-do-not-touch.md`.
- The Site keeper: its row `ui/settings-keeper-row.md`, its strip on the dashboard `ui/dashboard-v2-keeper-strip.md`.
- Help lines: `ui/settings-assistants-help-lines.md`. Bugs met: `workspace/assistants-pane-hunt.md`.
