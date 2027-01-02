---
name: assistant-memory-brief-reads
description: What a request to an assistant reads of the memory: the index without the texts, then only the texts that fit; the time and peak memory it took before and after
---

## What does a request to an assistant read of the memory?
- `ws_memory_brief()` (`includes/workspace/assistant_memory.php`) reads the three memories' rows without their texts, then the texts of the records it gives whole.

Related: assistant-memory-digest.md, channel-memory-search.md
