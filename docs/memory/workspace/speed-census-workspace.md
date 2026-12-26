---
name: speed-census-workspace
description: Speed census of the Workspace (2026-12-25): queries, CPU and time of each screen, repeating call and API read with 1 row and with 45, worst first
---

## How was it measured?
- Sandbox: MariaDB 10.11, PHP 8.3, OPcache on; an administrator. "1" is one row of each kind, "45" is 45 of each (channels, discussions, people, tasks, notes, unread lines; 40 direct messages) and one channel of 100,000 messages. Median of five; queries and CPU of the whole request.
- Letters are the causes in [[speed-census-workspace-cuts]].

## What costs the most, worst first?

| Screen or call | Queries 1 → 45 | CPU ms | Time ms | Cause |
|---|---|---|---|---|
| Notification list opened (`get_notifications`) | 113 → 3,617 | 11 → 156 | 23 → 464 | A |
| API messages of a channel with discussions | 125 → 1,894 | 14 → 82 | 30 → 303 | C |
| Channel with discussions, opened | 158 → 1,082 | 15 → 60 | 38 → 190 | C |
| API discussions of a channel | 49 → 982 | 11 → 51 | 21 → 175 | C |
| Bell count, every 20 s on every panel page | 27 → 731 | 6 → 31 | 9 → 100 | A |
| Channel with task cards | 146 → 366 | 16 → 41 | 41 → 101 | D |
| Settings: team | 94 → 350 | 22 → 49 | 41 → 127 | B, H |
| Settings: assistants / channels | 117 → 325 / 80 → 288 | 25 → 42 | 47 → 112 | B |
| Channels, My tasks, Board, Calendar, Decisions, My notes: the page | 94-102 → 302-310 | 35 → 40 | 62 → 100 | B |
| Channel with mails | 143 → 275 | 13 → 33 | 31 → 83 | E |
| Channel with files; its Files tab | 140 → 272; 62 → 194 | 15 → 35 | 37 → 80 | E |
| Live look (`ws_sync`), every 4 s | 63 → 270 | 10 → 19 | 22 → 64 | B |
| Workspace inbox (`ws_inbox`); API inbox, 30 rows | 51 → 260; 54 → 195 | 9 → 18 | 16 → 42 | A |
| Workspace list on other pages (`ws_side`) | 48 → 257 | 12 → 21 | 26 → 72 | B |
| Search, 45 messages found | 61 → 255 | 10 → 20 | 19 → 135 | F, G |
| Channel with agent questions / with an agent | 198 → 247 / 149 → 203 | 16 → 36 | 41 → 82 | F |
| One discussion, opened | 225 → 225 | 16 | 43 | C |
| API tasks | 42 → 218 | 11 → 26 | 18 → 63 | D |
| Today (`ws_home`) | 84 → 206 | 12 → 22 | 30 → 74 | F, G |
| Flows, the page | 152 → 192 | 79 → 85 | 112 → 241 | G |
| Channel with approvals / polls / read receipts | 142 → 190 / 143 → 187 / 139 → 183 | 14 → 32 | 35 → 72 | F |
| API agent requests | 32 → 174 | 11 → 17 | 19 → 34 | F |
| A guest's channel, staff side | 131 → 162 | 13 → 19 | 31 → 47 | F |
| Any channel, plain or 100,000 messages | 136 → 136 | 13 → 27 | 32 → 57 (102) | I |
| Board and API plan: the data | 43 → 126; 48 → 131 | 8 → 19 | 14 → 36 | H |
| API sync / channels | 34 → 123 / 30 → 119 | 10 → 17 | 18 → 56 | B |
| A Data table | 69 → 115 | 25 → 35 | 45 → 77 | H |
| My tasks, channel board: the data | 44 → 88; 41 → 84 | 9 → 18 | 17 → 38 | D |

## What does a screen left open cost a minute?
- A channel: 15 looks, 945 → 4,050 queries, 0.15 → 0.28 s CPU; twice that while an agent answers. A discussion beside it: 705 more. The bell on any panel page: 81 → 2,193.
- My notes 196, a guest's page 270, the online mark 17, the chat count 15; none grows.

## What is fine?
- No query a row: Incoming e-mail (85, with a conversation 97) and the Data list (52), as cut before; the notes list 32, one note 27, flow list 40, a flow 44, runs and one run 20, calendar data 44 (83-113 ms), a meeting 19, one task 59 → 80, agent card 23, guest's page 18, 40 → 59 when something changed.
