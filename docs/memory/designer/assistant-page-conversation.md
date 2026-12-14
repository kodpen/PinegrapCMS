---
name: assistant-page-conversation
description: The Studio Assistant remembers the page's conversation (#15123): 6 turns in full, 20 as lines, the 12,000-character block, Context's Conversation, "New conversation"
---

## What is the conversation?
- What the Assistant tab shows: the page's requests asked from the editor, and the asker's own requests for the whole site (the set of `pg_design_ai_requests_for_page()`), since the page's last "New conversation" mark. Never a channel message's or a note's request, nor another page's.
- Owner (2026-12-14): one talk a person and an assistant replaces the conversation a page (`workflow/decisions-made-product-233.md`); this file holds until plan `assistant-talk`'s AT7 lands and rewrites it.
- Owner (2026-12-12): the assistant fully remembers the last turns of a page's conversation (the person's words, its own replies, a short summary of its proposals), sees older ones as a summary; the Context meter counts it; "New conversation" resets it.

## What is a new request told?
- `pg_design_ai_work_brief()` (`includes/designer_ai_work.php`) puts one data block `conversation` before the brief, for Pinegrap AI (`pg_design_ai_start()`) and Claude (`ws_ai_briefing()`), oldest first.
- The newest 6 turns in full (`PG_DESIGN_AI_TALK_FULL`, `pg_design_ai_talk_full()`): status and time, the person's words (1,500 characters), the reply `note_reply` (2,000; a refused one's error), each proposal's status, summary and its first 6 rows (`steps.lines`); a turn without a proposal gives its work's list.
- Older turns one line each (`pg_design_ai_talk_line()`): the words cut to 120, then what was done (proposals with status, or the reply cut to 100); at most 20 (`PG_DESIGN_AI_TALK_LINES`).
- A turn without a tool call or a reply counts: every request of the set is a turn, whatever it did. Before #15123 only the newest 3 closed requests with work lines were told, without the reply.
- The block is at most 12,000 characters (`PG_DESIGN_AI_TALK_MAX`): over it the oldest full turn becomes a line, until it fits (`pg_design_ai_talk_text()`).
- The request a "Go on" takes up is left out: it is told in full as "work before the stop".

## How does the meter count it?
- The block counts as Conversation, not Pages read, for both assistants: `pg_design_ai_context_talk_tokens()` finds it in the brief (`pg_design_ai_context_measure()` for Pinegrap AI, `pg_design_ai_context_brief()` for Claude).

## What does "New conversation" do?
- A text button after "Compress" on the opened Context row (`designer_ai.js`), shown when the page has a request after the last mark. Anyone who may ask on the page may press it (`pg_design_ai_talk_mark()`, sub `ai_new_conversation`).
- It keeps a mark `{after, at, by}` in `data/design_ai/page-<page id>.json`, beside the work files; after is the newest request id of the site, so the next request is told nothing up to it. No table or column; at most 20 marks a page; pressed twice with no request between is one mark.
- The cards stay. `ai_state` sends `marks`; the list draws "New conversation · <time>" as a separator row above the first card asked after a mark (several in one gap are one row; one older than every shown card waits until "Show earlier" loads the cards around it, `assistant-tab-show-earlier.md`). The Context row reads 0 % until the next request.

## Where are the tests?
- `tests/designer_ai_work_test.php` (turns, limit, marks, what belongs), `tests/designer_ai_context_test.php` (the meter's kind).

Related: docs/memory/designer/designer-assistant-work-list.md, docs/memory/designer/designer-assistant-context.md
