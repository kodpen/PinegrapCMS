---
name: workspace-everyone-agent-notice
description: How an agent learns that its @herkes wakes no agent: the instructions' line, the brief's "Who wakes here" closing line, the write's notice (#14091)
---

## How does an agent learn that its @herkes wakes no agent?
- Owner (2026-12-06): "ajan @herkes etiketini kullanabildiğini sanıyor, ama sadece ben anılıyorum … ya herkes etiketini kullanabilsin ya da kullanamadığını api talimatlarında görsün" (#14091). The second way was taken: the wake rule and who gets a mention line stay (`workspace-everyone-mention.md`); the agent is told.
- Symptom it fixed: the merging agent ended its train messages with `@herkes` for the coordinators and the architect; none woke, and only the owner got a mention line each train.
