---
name: assistant-reads-drafts
description: Which drafts, scheduled and waiting records an assistant reads (#21421): the word "drafts", a waiting content change, a Studio proposal by its handle; the asker's right at each read
---

## Whose right decides whether an assistant reads a draft?
- The asker's own right to open that draft on its panel screen, asked at each read with the asker's account, never taken from an earlier turn's answer. The assistant's application must hold the scope as well: `ws_ai_viewer()` carries no scopes, so `ws_ai_draft_reads_pages_scope()` takes Pinegrap AI's own.
- "It is not there" and "you may not read it" are the same words (`WS_AI_DRAFT_READS_NONE`; a card: "no card by that handle").
- A post or submission: the form's folder right and `forms:read`; an invoice: the accounting right; a page's waiting change: its editor, or a designer or administrator (role 1 or lower), who decides it. A manager does not decide one and reads none.

## Where are drafts read?
- In the asker's own talk, a canvas of it and the Studio (`ws_ai_draft_reads_window()`). A channel opens nothing: the word is not offered, and one sent anyway answers the plain read with a note. Claude's route is 404 for a channel's request.

## How does an assistant ask for them?
- Pinegrap AI: `drafts: true` on `read_posts`, `read_site` and `read_module` (`ws_ai_draft_reads_added()`), no new tool. Without it a list answers what it did. With it drafted, scheduled and unsent rows come marked (`ws_ai_draft_reads_mark()`): "Draft", "Scheduled", "Waiting for approval"; a post also with its tag and how it is changed ([[assistant-post-change]]). All in `includes/workspace/ai_draft_reads.php`, loaded by the readers.
- A sent post that does not show yet is "Scheduled" by its date, unless its Status keeps it off the site ([[assistant-post-dates]]).
- Claude: `GET /workspace/claude/requests/{id}/drafts?kind=posts|form_submissions|invoices|content_changes&of_id=` (`api_claude_drafts.php`), Claude's key only, not MCP; 409 once the request is closed or its asker is no longer a member.

## How is a change that waits for approval read?
- Beside the pages, as `waiting_changes`, never as the page's content; each value cut to 300 characters, at most 10 changes. An editor whose right does not reach the page list still reads their own.
- `read_page` answers `draft: true` for a page in a draft folder; a live page has no such field.

## How is a Studio proposal read back?
- The talk's next turn tells it with its state and the handle `s<id>`; `read_card` opens it with its rows. Only in the talk it was made in, for its person, while they may still use the Studio.

## What does a page's tag show?
- "Waiting for approval" or "Draft" as the tag's status (`ws_refs_page_status()`): a pill on the tag's own card, the hover title of a chip. Only for a reader who may open the page; an assistant's reader gets none.

## Tests?
- `tests/workspace_ai_draft_reads_test.php` (its people and rights in `tests/helpers/ai_draft_reads_run.php`).
