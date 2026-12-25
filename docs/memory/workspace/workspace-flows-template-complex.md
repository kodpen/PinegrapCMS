---
name: workspace-flows-template-complex
description: Three complex flow templates (Content calendar from a table, Message triage with a follow-up, The shop's weekly round): boxes, what the setup asks, the language of what they send
---

## Which are they?
- "Content calendar from a table", "Message triage with a follow-up" and "The shop's weekly round", in `ws_flow_templates()` (`includes/workspace/flow_templates.php`), built by `workspace-flows-template-format.md`.

## In which language does a template write?
- Architect (2026-12-25): what a template sends to somebody outside the shop (a buyer, a subscriber, a visitor who wrote) is written in the site's own language, never in the panel language of the person who presses "Use"; what it writes for the shop's own people stays in that person's language.

Related: docs/memory/workspace/workspace-flows-template-adding.md, docs/memory/workspace/workspace-flows-template-setup.md
