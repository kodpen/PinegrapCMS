---
name: channel-memory-api-permissions
description: The memory over the API and MCP: permissions memory:read and memory:write, a person's own memory at /workspace/memory/mine, whose key has none, the pause, the Site Log line
---

## Which permission opens which memory?
- `memory:read` ("Read memory") and `memory:write` ("Write memory"), two rows of the Workspace group in Application Access: the general memory and the own memory of the person the call acts for. Writing takes reading in: a read route names both.
- A channel's memory stays under `workspace:read` and `workspace:write`. An application that holds only those keeps what it had: the channels' records, and the general memory while its owner may post in an agent channel. It meets no person's record (404).
