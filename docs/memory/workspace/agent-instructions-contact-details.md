---
name: agent-instructions-contact-details
description: What an application agent may do with contact details it reads over the API: for its own work, the field named and never the value where others read
---

## What do the agents' instructions say of contact details?
- Architect (2026-12-27): e-mail, phone, postal address, identity and tax numbers and bank account that an agent reads over the API are for its own work. In a channel, a task or a talk others read it names the field, never the value; with a guest among the readers it says that the person should ask in their own talk.
- One line of the never-list (`ws_agent_instructions_never_lines()`, `agent_instructions.php`).

## Why is it a rule of the text and not of the site?
- An application agent's own reads name no request: its key's scopes hold them, and what it writes in a channel is its own act. The parameter `request` is read for Claude's own key alone (assistant-claude-request-reads.md) and ignored for every other application.
