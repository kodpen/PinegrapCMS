---
name: assistant-answer-census
description: Census of what an assistant answer carries (each change card, a task, a picture, a link button) on each place it is drawn: finished there, a link on, or a dead end with its bug issue
---

## What is counted?
- Owner (2026-12-21, `workflow/decisions-made-product-271.md`): the gaps are found by us. Each thing an answer carries, on each place that draws the talk: can the person finish it there, or does a link take them where they can.
- Rows: the card shapes of `ws_talk_change_card()` (`record` is every kind of `ws_change_types()`), a proposed task (`ws_ai_drafts`), a page's design proposal, then the pieces of `ws_talk_extras()`.

## What does each place do?
- `act` finished there; `link` a link or button opens where it is finished; `—` never carried there; `dead #n` nothing goes on, bug issue n; `fixed by #n` a dead end that PR closes.

| Thing | Panel | Workspace | Channel | Studio | Canvas tab | Dashboard |
|---|---|---|---|---|---|---|
| `record` | act | act | act | dead #17247 | act | link |
| `bulk` | fixed by #17229 | fixed by #17229 | act | dead #17247 | fixed by #17229 | fixed by #17229 |
| `mcp_call` | fixed by #17229 | fixed by #17229 | act | dead #17247 | fixed by #17229 | fixed by #17229 |
| `flow` | act | act | act | dead #17247 | act | link |
| `scheduled` | act | act | act | dead #17247 | act | link |
| `memory_record` | act | act | act | dead #17247 | act | link |
| `task_draft` | fixed by #17290 | fixed by #17290 | act | dead #17247 | fixed by #17290 | fixed by #17290 |
| `page_design` | act | act | — | act | act | link |
| `picture` | act | act | — | dead #17247 | act | link |
| `video` | act | act | — | dead #17247 | act | link |
| `document` | act | act | — | dead #17247 | act | link |
| `design` | act | act | link | dead #17247 | act | link |
| `live_page` | act | act | act | dead #17247 | act | link |
| `links` | link | link | link | dead #17247 | link | link |
| `feedback` | act | act | — | dead #17247 | act | link |
| `permission` | act | act | act | act | act | link |

## Why is each place so?
- The panel's column, the Workspace included, and the Canvas tab draw the same `pgAssistantCards.under()`; a card decides through `assistant_talk_decide`, so they agree.
- Channel: the Workspace's own card. Pictures, videos, documents and page design are talk tools only; a canvas is the channel's file line; tags are chips.
- Studio: lines asked elsewhere get read-only cards (`pg_design_ai_tab_cards()`) and no pieces or links. Its own page's request is decided there.
- Dashboard: only the newest line; "Open the talk" opens the column, so it is as good as the panel.
- `bulk` and `mcp_call` said "Decide it in the Workspace." with no way on (#17227); `flow` and `scheduled` were opened by #17218.

## What holds it?
- `tests/assistant_answer_census_test.php` reads this table: every card shape in `ws_changes_map()` and piece of `ws_talk_extras()` has a row, and a change row has no `—`. A shape added later fails until placed here.
- A fix changes its cells; a new place is a new column and a test line.

Related: docs/memory/workspace/assistant-talk-overview.md, docs/memory/ui/assistant-panel-cards.md
