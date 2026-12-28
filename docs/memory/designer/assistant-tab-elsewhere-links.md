---
name: assistant-tab-elsewhere-links
description: The Studio's Assistant tab, under a line asked elsewhere: "Decide it in the Workspace." for a waiting card, the pieces it does not draw by kind, and "Open in Workspace"
module: designer_ai_talk
---

## What stands under a line asked elsewhere?
- The tab draws such a line read only (`assistant-page-conversation.md`). Under its answer one quiet row (`lineAway()`, `designer_ai.js`; PR #17259, issue #17247):
- "Decide it in the Workspace." when one of its cards waits (`waiting` from `pg_design_ai_tab_cards()`: a record, bulk, MCP call, flow or scheduled draft, or a page's design proposal).
- The pieces the tab does not draw, by kind: "2 pictures · 1 document · 3 links" (pictures, videos, documents, designs, link buttons). Counted through `ws_talk_extras()`, as the Workspace talk reads them (`pg_design_ai_tab_piece_counts()`); worded by the pure `pg_design_ai_tab_pieces_text()`.
- "Open in Workspace": `workspaceUrl` + the talk's assistant tag, `workspace.php?assistant=<tag>`, in a new tab, where the Assistant column opens on it; the same talk, where every card acts and every piece opens.
- Nothing waiting and nothing made: no row.

## Why a link and not Apply/Dismiss in the tab?
- The census rule: every card on every place has an action there or a link to where it is finished. A link closes the dead end, as the Dashboard's "Open the talk" does; the shared talk cards (`pg_assistant_cards.js`) are not drawn in the Studio.
- Symptom before: a waiting proposal asked in the panel showed "Waiting" in the Studio with no way on; pictures and link buttons were not drawn nor named.

## What tests it?
- `tests/designer_ai_talk_test.php`: `test_designer_ai_talk_pieces_text`, `test_designer_ai_talk_lines_carry_pieces`.

Related: docs/memory/designer/assistant-page-conversation.md, docs/memory/workspace/assistant-talk-overview.md
