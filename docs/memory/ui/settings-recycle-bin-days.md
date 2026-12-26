---
name: settings-recycle-bin-days
description: Where the Recycle Bin's days are set (Visitors and privacy › How long we keep data › Recycle Bin): which bins read them, the limits, who changes them, what a shorter figure does
module: privacy_retention
---

## Where are the Recycle Bin's days set?
- Site Settings › Visitors and privacy › How long we keep data (`pgset-retention`), row "Recycle Bin". Before, `config.recycle_retention_days` was read by every bin and no screen wrote it.
- It is a column of `config` (NOT NULL, default 30), not a `config_text` row: the save writes the column the readers already use.

Related: docs/memory/ui/settings-privacy-retention.md, docs/memory/workspace/task-bin.md, docs/memory/workspace/workflow-tables-bin.md
