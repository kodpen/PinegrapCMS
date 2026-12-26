---
name: talk-assistants-list
description: One function (ws_talk_assistants) says which assistants a person can talk with: Pinegrap AI, Claude and every active model assistant that passed its test; who reads it, what stays a pair
---

## Which assistants can a person talk with?
- `ws_talk_assistants()` (`includes/workspace/access.php`) gives them: `ai`, `claude`, then `model:<id>` of every active model assistant whose test holds. Every place that lists or checks a talk's assistants reads it.

Related: docs/memory/workspace/model-assistants.md, docs/memory/workspace/assistant-talk-overview.md
