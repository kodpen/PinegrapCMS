---
name: workspace-assistant-load
description: What loads the assistant's files (ai.php and its files), what bootstrap.php keeps of them, the list file that names the assistant's kinds, how a caller asks for them
---

## Who loads the assistant's files?
- What runs the assistant: `includes/workspace/ai.php` and its files are required by the function that needs them, never by `bootstrap.php`. A call that reads channels, tasks or notes does not compile them.
- A caller requires the file, never asks `function_exists()` whether it is there.

Related: docs/memory/workspace/workspace-parts.md, docs/memory/platform/request-memory-limit.md, docs/memory/workspace/workspace-part-job.md
