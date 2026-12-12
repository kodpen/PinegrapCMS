---
name: assistant-tab-show-earlier
description: "Show earlier" in the Studio's Assistant tab (SA9c): the quiet row above the oldest card, ai_earlier loads the 10 requests before it, the row stays while more are left, dividers drawn in place
---

## What does the tab's list show?
- The page's newest 10 requests (`ai_state`), oldest card at the top. While older ones are left (`more`), a quiet row "Show earlier" stands directly above the oldest card: a muted text button with a chevron, no fill (`.sd-ai-earlier`, `style_designer.css`).
- Pressed, it asks `ai_earlier` with `page_id` and `before` (the oldest shown id) and gets the 10 requests before it, newest first, and `more`. They join below the shown ones in the newest-first list (`PgDesignerAIList.withEarlier()`, none twice), so they are drawn above; the reader stays where they were (the scroll keeps its distance from the bottom). The row goes once none are left.
- Reopening the tab, or a page switch, reads the newest 10 again.

## Where are the dividers drawn?
- "New conversation" rows come from `PgDesignerAIList.separators()` on whatever cards are loaded: above the first card asked after a mark. A mark older than every loaded card is left out until "Show earlier" loads the cards around it; then it stands in its place.

## What is the server side?
- `pg_design_ai_requests_page($page_id, $limit, $viewer, $before)` reads one row past the page; `pg_design_ai_requests_cut()` (pure) gives the rows and `more`. `pg_design_ai_requests_for_page()` keeps returning the rows alone. The set is the tab's: the page's editor requests and the viewer's whole-site requests, never a channel message's or a note's.
- `ai_earlier` is listed with the other `ai_*` subs in `includes/panel/designer.php` and the page cache's clean list (`includes/fn/page_cache.php`).

## Does it change what the assistant is told?
- No. The brief's conversation is read by `pg_design_ai_work_brief()` on its own (`assistant-page-conversation.md`); loading earlier cards only shows them.

## Where are the tests?
- `tests/designer_ai_earlier_test.php`: the cut (10 before, more left or not) and, in Node, the joined list, the next `before`, the dividers in place. The pure rules sit at the top of `assets/js/designer_ai.js`, before the editor's guard, so Node can run them.

Related: docs/memory/designer/assistant-page-conversation.md, docs/memory/designer/designer-assistant-work-list.md, docs/memory/designer/designer-assistant-overview.md
