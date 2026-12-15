---
name: assistant-talk-studio
description: Plan assistant-talk, step AT7 in detail: the Studio's Assistant tab shows the person's one talk, a request is a line of it, folded rows, one New conversation, the page memory goes
priority: 6
---

## What changes, and what stays?
- `studio.html`, board S1 and its notes (`assistant-talk-drawing.md`); `workflow/decisions-made-product-233.md`.
- Stays as built (`designer/designer-assistant-overview.md`): the tab, its Context row and ring, the scope line, the work list, the proposal, check and picture cards, the Console's permission card, the writing box, `designer_ai.js` and the `--sd-*` look.
- Changes: which lines the tab lists, what a request is told, what "New conversation" marks.

## How does a request join the talk?
- `pg_design_ai_ask()` opens the asker's talk with the chosen assistant (`ws_talk_open()`), writes the person's words as its line with the place `studio:<page id>`, and keeps the request row as today (`page_id`, `node_id`, `design_base`, `note_text`) with the talk's `channel_id` and the line's `message_id` beside them.
- `pg_design_ai_request_answer()` keeps writing `note_reply` and also writes the answer as the talk's line, so the panel and the Workspace show it. The page's proposals stay `design_proposals` rows.
- In another place a design answer's proposals are one card: "Design proposal · Home page", its summary rows, and one button "Open in the Studio"; they are applied only there.

## What does the tab list?
- The talk's lines since its last "New conversation" (`pg_design_ai_requests_for_page()`'s set goes): a line asked on this page is today's card; lines asked on another page or screen are one folded row under their place line, "Orders · 4 lines", opened in place as plain bubbles and text, with their cards read only.
- "Show earlier" (`designer/assistant-tab-show-earlier.md`) pages the talk's lines.
- A request made before this step has no line of a talk and is not listed; nothing is deleted. The tab was never released: no site loses one.

## What is a request told?
- `pg_design_ai_work_brief()` takes AT3's `conversation` block in place of its own; `pg_design_ai_talk_full()`, `pg_design_ai_talk_line()`, `pg_design_ai_talk_text()` and their three constants go, with their tests moved to AT3's.
- The Context row and the ring read `ws_talk_context()` for Conversation; Pages read, Recipes and Tools stay the request's own figures.

## What does "New conversation" do here?
- It is the talk's (`ws_talk_new`, AT3): one press resets the memory in every place. The sub `ai_new_conversation` calls it; `pg_design_ai_talk_mark()` and the marks in `data/design_ai/page-<page id>.json` are no longer written or read.
- The mark row and the folded row "Previous conversation · n lines" are drawn as in the panel (AT5), in the tab's look.
- "Compress" keeps its two acts: the running request's fold as today, and AT3's mark for the talk.

## What must not be skipped?
- Search first: every caller of `pg_design_ai_requests_for_page()`, `pg_design_ai_requests_page()`, `pg_design_ai_request_present()`, `pg_design_ai_talk_*` and of the `marks` the `ai_state` answer sends.
- A person's tab never lists another person's line on the same page: two designers on one page each see their own talk. The PR says how it was tried.
- "Go on", Stop, Apply, Compare, Dismiss, the checks after an apply and the Console's permission work as before: `tests/designer_ai_*_test.php` pass, changed only where they read the set or the marks.
- A card's foot wraps in the 336 px pane: the picture card's three buttons were cut with Turkish labels (found on the drawing); fix it here.
- `designer/assistant-page-conversation.md` is rewritten for the one talk; the designer files naming the page's conversation are corrected.

## Screen check?
- The tab on a page with lines of two places, the folded row shut and opened; a request running; a design proposal applied; "New conversation" pressed; the same talk in the panel's Assistant with the design answer's card.
