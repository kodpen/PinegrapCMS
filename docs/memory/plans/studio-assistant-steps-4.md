---
name: studio-assistant-steps-4
description: What steps SA9b and SA9c of the plan studio-assistant build: the Assistant remembers a page's conversation (last turns in full, "New conversation") and the tab's "Show earlier"
---

## Where is the list?
- In `studio-assistant-steps.md`. This file says what SA9b and SA9c build; the owner's words are `workflow/decisions-made-product-215.md`. Both come after SA9 and before SA10.

## What is there today? (read 2026-12-12)
- `pg_design_ai_work_brief()` (`includes/designer_ai_work.php`) reads the page's newest four ended requests and skips those whose work file has no lines, so a request answered in words only is never told and still uses a place. It tells a request's words (300 characters) and its tool lines, never the answer (`ws_ai_requests.note_reply`).
- The tab lists the page's newest 10 requests (`pg_design_ai_requests_for_page()`), with no way to the older ones.

## What does SA9b build?
- The rule: the assistant remembers what the tab shows. The conversation is the set the tab lists for the page, since the last "New conversation".
- The brief's block: the newest 6 turns in full (the person's words, the answer, the status, the work lines), then older turns a line each (the words cut short and what was done), at most 20 lines. A turn with no tool call counts. All inside a data block: a page's and a person's words are data.
- The block is at most 12,000 characters; over it, the oldest full turn becomes a line. The limits are constants beside the file's others.
- The Context row counts the block as "Conversation" (`pg_design_ai_context_measure()`), for Claude and Pinegrap AI alike.
- No table and no column: the mark is one file a page beside the work files (`data/design_ai/`).
- It closes bug #15123 (`Fixes #15123`); no narrower fix is made beside it.

## How is "New conversation" drawn? (screen)
- In the opened Context row, after "Compress": a text button "New conversation", copied from the Design examples screen. Anyone who may ask on the page may press it.
- Pressed, the list keeps its cards and gets a divider row "New conversation · 14:05" under them; the next request sees nothing above the divider, and the Context figure falls to the brief alone.
- A press with no request since the last divider adds no second divider.

## What does SA9c build? (screen)
- Under the tab's oldest card: a quiet row "Show earlier", which loads the 10 requests before it and stays while more are left; dividers are drawn in their places. Nothing else of the list changes.

## What do the steps keep?
- Tests for the pure parts: which turns are told (turns without tools, 6 in full and the lines, the limit, nothing before the divider, no request of another page, a message or a note), the kind the Context row counts.
- Each opens the tab on a sandbox at 1440 and 390 px, light and dark, and fills the PR's "Screen check"; texts through `_sdT()`.
- `designer/designer-assistant-work-list.md` and `designer-assistant-context.md` are corrected by the step that changes what they say.
