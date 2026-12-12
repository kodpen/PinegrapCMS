---
name: decisions-made-product-215
description: Decisions made, product part 215 (2026-12-12): the Studio's Assistant remembers the last turns of a page's conversation in full, older ones as a summary; "New conversation" starts over
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-214.md`.

## How much of a conversation does the Studio's Assistant remember? (owner, 2026-12-12, agent channel poll 111, message 1737)
- How it came up: the owner tried the Assistant tab on a page with ten requests. A correction ("that was a misunderstanding", "I already changed that") had nothing to refer to, and asked whether it saw the history the assistant answered that it saw the last request only.
- What was there: a new request was told the words and the tool lines of at most three earlier requests, never the assistant's own answers; a request answered in words only was skipped and still used up a place (bug #15123). The tab showed a "Conversation" figure all the same.
- Why it needed him: how much the assistant remembers is how the product behaves, and it costs tokens on every request.
- Owner (2026-12-12): he chose "Son turları tam hatırlasın". The last turns of the page's conversation reach every request in full (the person's words, the assistant's answers, a short summary of what was proposed); older turns are summarised; the Context figure counts it; "New conversation" starts over.
- Not chosen: "Yalnız dar düzeltme" (three earlier requests with their answers), "Her istek tek başına" (no memory, the Conversation words taken off the tab).

## What did the architect settle around it?
- The rule: the assistant remembers what the tab shows. The conversation is the page's Assistant requests since the last "New conversation".
- The newest 6 turns in full, older ones a line each (at most 20), the whole block at most 12,000 characters; over it, the oldest full turn becomes a line. A turn with no tool call counts.
- No table and no column: the mark of "New conversation" is a file beside the work files.
- The same for Claude and Pinegrap AI. Bug #15123 is closed by this step, not by a narrower fix.
- Built by SA9b and SA9c of plan studio-assistant (`designer/assistant-page-conversation.md`, `designer/assistant-tab-show-earlier.md`).

Related: docs/memory/workflow/decisions-made-product-214.md, docs/memory/designer/designer-assistant-context.md, docs/memory/designer/designer-assistant-work-list.md
