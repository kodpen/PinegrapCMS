---
name: assistant-chain-rows
description: A chain of proposed changes in ws_ai_changes: chain_id and chain_position, the readers (steps in order, the step that runs next, the state of the whole chain) in change_chain.php
---

## How does a row say it belongs to a chain?
- `ws_ai_changes.chain_id` (0: no chain) and `ws_ai_changes.chain_position` (1 and up). A row without a chain is read, applied and dismissed as any single card.

Related: docs/memory/workspace/workspace-record-changes.md, docs/memory/workspace/agent-risk-tiers.md
