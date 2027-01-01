---
name: open-screens-few-workers-table
description: What each open panel and Workspace screen asks the server by itself, how often, how long it takes and its memory, measured on a filled site with PHP-FPM (2027-01-01, #24263)
---

## What does every panel screen ask?
| Question | Every | Time | Peak memory |
|---|---|---|---|
| `check_unread_notifications` | 20 s (5 s in a call) | 13 ms | 20 MB |
| `user_online_check` | 50 s | 10 ms | 8 MB |
| `sitemap_check` | once on load | 11 ms | 14 MB |

- About one thousandth of a worker for an open tab. The lists, File Manager, Performance Log, the till, packing, the Planning Board, My Tasks, Work Calendar, Timeline, Flows, Data tables and the Inbox asked nothing else in a minute.

## What do some ask beside it?
| Screen | Question | Every | Time |
|---|---|---|---|
| Channel | `ws_sync` | 4 s (2 s while an answer is waited for) | 60 ms, 14 MB |
| My Notes, a note open | `ws_note_get` | 15 s (5 s while an assistant is asked) | 29 ms |
| My Notes | `ws_notes` | 30 s | 40 ms |
| New dashboard | `dashboard_cards` | 60 s (the person's refresh time) | 24 to 180 ms, 28 MB |
| Old dashboard | `get_widgets_data` | 60 s | 83 ms, 24 MB |
| Channel info with an agent | `ws_channel_activity` | 60 s | not timed |
| Team chat | `chat_poll`, `chat_bootstrap` | 5 s (2 s while typing), 15 s | 15 ms |
| Visitor's chat, once begun | `site_chat_poll` | 4 s open, 20 s shut | not timed |
| Door check-in, an event chosen | `counts` | 15 s | not timed |
| Studio | `designer/presence` | 20 s, hidden too | not timed |

- An open channel is the dearest: 1.5 % of one worker. Ten of them: about 3 % of five workers.

## On what was it measured?
- PHP 8.3 with OPcache, MariaDB 10.11, four processors; 63,000 messages in 26 channels, 4,000 tasks, 3,000 e-mail conversations, 3,000 products, 12,000 orders, eleven panel accounts.
- Opening a channel screen costs more than minutes of it standing open: `ws_bootstrap` 100 ms, `ws_channel_open` 89 ms, `ws_conversation_timeline` 52 ms, `ws_tick` 35 ms.

Related: docs/memory/platform/open-screens-few-workers-hunt.md, docs/memory/ui/panel-background-polls.md, docs/memory/workspace/workspace-list-query-count.md
