---
name: assistant-change-tool-whatever-the-verb
description: Pinegrap AI is given propose_change whatever verb a request uses; how a plain question is told apart, what a short line goes on with, the answer that denies a tool sent back once, the group's size
---

## When does a request take the tools that propose a change?
- Every request takes the `change` group but one that plainly asks or reads: `ws_ai_only_asks()` in `includes/workspace/ai_request_asks.php`. The wording never decides whether the assistant can do the job (#21846, PR #21854).
- Before, a list of verb stems called it: "yazımın başlığını … yap", "Etkinliği cumaya al", "Move the event to Friday" got no propose_change, and the model said "I have no tool for this" instead of calling load_tools.
- No list of verbs is made longer for this: it never holds every verb, and short ones match inside other words. The stems left in the group only mark a part of a question that is a change ("cancel it, when is it paid back?").

## What is a plain question?
- Every sentence is one: a question mark, a question word, mi/mı, "list", "summarise", "show me", a greeting. A question no longer carries the group because it says fiyat, stok or price.
- Doubtful takes the group: "Son siparişler", "Show the latest orders", and so do polite requests ("alabilir misin", "can you move").
- Only Turkish and English are told apart. In another language a question mark says so, anything else takes the group; the text of a voice message is read by the same rule.
- The screen's line behind the words is not read (`assistant-request-person-words.md`).

## What of the other groups that write?
- Task, schedule, flow, design, live page, canvas, picture, post, document and voice are still called by their nouns: all of them would be nearly the whole tool list. `propose_change` covers forms, calendar events and orders.
- In the person's own talk a line that asks nothing keeps the writing groups of the newest earlier line that called any (`ws_ai_groups_kept()`), so "make it darker" after a poster has the canvas tools. It looks at five lines at most, since the last New conversation and the Compress mark; a question in between ends the subject.
- A new group goes into `ws_ai_writing_groups()` or into the reading list of `tests/workspace_ai_request_asks_test.php`, which fails until it is in one.

## What if the model still denies a tool?
- `ws_ai_denied_told()`, once a request, for `answer` and for `fail`: the change group is loaded, the other writing groups left are named, and the model answers again. The person sees one answer.
- Not after a proposal or a card, not when the asker's rights leave nothing to load, and not when the words name a right, a permission or the PIN. The denial is read in Turkish and English.
- The Studio, a flow's job, the daily digest and an MCP server's alias keep their own lists and are not sent back.

## How big is the change group?
- About 54,800 characters a step with every gate open (2026-12-27; `workspace-ai-step-size.md` has the way of measuring), and it grows with every kind of record. The step without any group is about 19,100.
- `propose_change` alone is 49,300, nearly all of it the list of kinds. The three largest: product 7,600, variant_set 3,700, product_new 2,900.
- On dev with every module open `propose_change` is 81,816 characters; a call with the group reads 50,000 to 70,000 tokens, one without about 17,000 (#21873, 2026-12-27).
- The tests' token figure scales by the size of the whole request, which grew from 75,600 to 161,900 characters since 2026-12-20, so it now says too little.
