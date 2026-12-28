---
name: assistant-memory-undo
description: What Undo brings back of a memory record an assistant wrote, corrected or removed, what the change record keeps for it and when its words go
---

## What does Undo bring back?
- For 7 days, whoever pressed or nobody: `ws_agent_undo_always()`. A new record goes, a corrected one gets its words back, a removed one is back under its number with its dates and writer (from the change's `snapshot`, taken again at the removal, so a pin or an expiry given while the card waited is kept). Not where somebody changed it since.
- A record that held a secret leaves none of its words on the card, so it has no Undo (`ws_memory_record_kept()`).
- After the 7 days `ws_memory_sweep()` empties the change of its words; an erasure empties those of the person's own memory at once (`core/person-assistant-memory-privacy.md`).

Tests: `tests/assistant_memory_write_test.php`.

Related: assistant-memory-writes.md, core/person-assistant-memory-privacy.md
