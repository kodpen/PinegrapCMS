---
name: channel-opening-cost
description: What opening a Workspace channel costs (ws_channel_detail() and the first page of messages) for a small channel, one of 5,000 messages and one of 50 page and canvas cards, measured on a sandbox
---

## What does opening a channel cost?
- `ws_channel_detail()` (`includes/workspace/channels.php`) does the same work whatever the channel holds. The cards of live pages and canvases read their own records.
