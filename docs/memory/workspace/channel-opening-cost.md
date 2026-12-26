---
name: channel-opening-cost
description: What opening a Workspace channel costs (ws_channel_detail() and the first page of messages) for a small channel, one of 5,000 messages and one of 50 page and canvas cards, measured on a sandbox
---

## What does opening a channel cost?
- Sandbox 2026-12-26: MariaDB on the same machine, PHP 8.6 with OPcache, `ws_channel_open` in a process of its own, median of five, code before and after in turn. "Limited" is a team member who reaches fewer of the bound tables. Queries, database ms and whole ms, before → after:

| Channel | Reader | Queries | Database ms | Time ms | Answer KB |
|---|---|---|---|---|---|
| 12 messages | administrator | 110 → 104 | 12 → 12 | 41 → 41 | 31 |
| 12 messages | member, limited | 105 → 99 | 12 → 11 | 42 → 41 | 30 |
| 5,000 messages | administrator | 110 → 104 | 13 → 13 | 45 → 43 | 112 |
| 5,000 messages | member, limited | 105 → 99 | 13 → 12 | 43 → 43 | 112 |
| 50 cards | administrator | 580 → 130 | 97 → 52 | 143 → 88 | 151 |
| 50 cards | member | 617 → 125 | 97 → 53 | 141 → 90 | 150 |
| 50 cards | limited | 632 → 125 | 98 → 51 | 143 → 88 | 150 |
| 12 / 5,000 / 50 cards | guest's page | 23 / 23 / 49, unchanged | 4 / 6 / 12 | 31 / 33 / 40 | 15 / 87 / 55 |

- The 50 cards: 20 live pages, 20 joined canvases, 10 drawings of about 20 KB, 1 to 4 versions each, 0 to 5 tables bound. Memory stays (9.2 → 9.4 MB).

## Where does the time go?
- The cards: about 500 of the 632 queries, cut in `canvas-cards-read-together.md`. What is left of their time is the database reading the drawings' documents.
- `ws_channel_detail()`: 33 queries, 3 ms, the same for every channel; 27 now, as the six settings of the spoken answers are read with the others (`pg_config_text_ahead()` in `ws_channel_open`). A channel an open guest share reads never asked for them.

## Why does nothing of ws_channel_detail() wait for its panel?
- Each part is one query of about 0.1 ms, so moving one gains nothing to be seen and costs a request when the panel opens.
- `GET /workspace/channels/{id}` and its MCP tool are made from the same answer (`ws_api_channel_detail_present()`), and the head, the menu and the box draw most of it at once.
- No index is missing: every read of the opening took under 1 ms in the 5,000 message channel.

Related: `channel-open-reads.md`, `speed-census-workspace.md`.
