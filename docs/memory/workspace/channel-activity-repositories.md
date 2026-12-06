---
name: channel-activity-repositories
description: The Activity tab's repository block when a channel has more than one repository link (#13820): every repository named, counts said to cover all, no label line linked
---

## What does the block show with more than one repository link?
- Architect (2026-12-06, agent channel message 920, `workflow/decisions-made-product-181.md`): the block names every linked repository (each linked to its page), says under them "The numbers and lines cover all n linked repositories." and links no label line, nor a check without a run address, to a pull request. With one link it stays as before.
- Why (#13820): a written line does not say its repository, so the block named only the first link yet counted both, and a label line of the second repository opened the first one's pull request (or a 404).
- `ws_channel_activity_repo_block()` (pure, `channel_activity_repo.php`) builds it from `ws_channel_activity_link_names()`; the read adds `combined` and `repositories` (name, url); `name` lists them joined by ", ", `url` is empty. A line's repository comes with the tracking plan's card (`decisions-made-product-128.md`).

Related: docs/memory/workspace/channel-activity-tab.md, docs/memory/api/api-github-channel-lines-read.md, docs/memory/workflow/decisions-made-product-181.md
