---
name: assistant-setting-proposed
description: How Pinegrap AI proposes a site setting: the one record without an id to read first, the values and the screen it is told, "it is already so" (#21868)
module: settings_fields
---

## How does an assistant know the record?
- The settings are one row, so there is no id to guess: `propose_change` takes the kind `setting` without the "Do not guess ids" check. Before, Pinegrap AI could propose no setting at all (#21868).

Related: docs/memory/workspace/workspace-setting-change.md, docs/memory/workspace/pinegrap-ai-overview.md
