---
name: assistant-tab-show-earlier
description: "Show earlier" in the Studio's Assistant tab: the quiet row above the oldest line of the talk, ai_earlier reads the 20 lines before it with their cards, the row stays while more are left
---

## What does the tab's list show?
- The newest 20 lines of the person's talk since its last New conversation (`ai_state`, `assistant-page-conversation.md`), oldest at the top. While earlier ones are left (`more`), a quiet row "Show earlier" stands directly above the oldest line: a muted text button with a chevron, no fill (`.sd-ai-earlier`, `style_designer.css`).
- Pressed, it asks `ai_earlier` with `agent`, `page_id` and `before` (the oldest shown line's id) and gets the 20 lines before it, the cards of those asked on the page, and `more`. Lines join with `PgDesignerAIList.lines()` (oldest first, none twice), cards with `withEarlier()`; the reader stays where they were (the scroll keeps its distance from the bottom). The row goes once none are left.
- Once none are left and a New conversation was pressed, "Previous conversation · n lines" stands at the top; opened, it reads the lines before the mark (`ai_earlier` with `past`) and has its own "Show earlier".
- Reopening the tab, a page switch or another assistant reads the newest lines again.

## What is the server side?
- `pg_design_ai_tab_state()` / `pg_design_ai_tab_page()` (`includes/fn/designer_ai_talk.php`) read one line past the page. `ai_earlier` is listed with the other `ai_*` subs in `includes/panel/designer.php` and the page cache's clean list (`includes/fn/page_cache.php`).

## Does it change what the assistant is told?
- No. The brief's conversation is the talk's (`workspace/assistant-talk-told.md`); loading earlier lines only shows them.

## Where are the tests?
- `tests/designer_ai_earlier_test.php`: in Node, the joined lines and cards. The pure rules sit at the top of `assets/js/designer_ai.js`, before the editor's guard, so Node can run them.

Related: docs/memory/designer/assistant-page-conversation.md, docs/memory/designer/designer-assistant-work-list.md, docs/memory/designer/designer-assistant-overview.md
