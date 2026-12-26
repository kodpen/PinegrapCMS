---
name: assistant-memory-digest
description: What an assistant is given of the three memories with a request: the one builder, which window gets which memory, the pinned general texts and their budget, the tool that reads one record
---

## What does an assistant get of the memory with a request?
- One builder, `ws_assistant_memory_parts()` (`includes/workspace/assistant_memory.php`), for Pinegrap AI, Claude and a model assistant, and for an agent's brief: the index of the memories that window may read, and the texts of the pinned general records inside a budget.
