---
name: site-keeper-brief-apart
description: A text a stranger wrote is never put into the user message of a Site keeper call that carries tools; how the start of its conversation, a PDF and a picture's name keep to it (#23668)
---

## What is the rule?
- Architect (2026-12-30): a text a stranger wrote never stands in the user message of a call that carries tools. The model gets it as a tool's answer, or in a call without tools (`pg_ai_chat()`).

## How does a run's first message keep to it?
- `ws_ai_start()` passes the start of every request of the keeper's through `ws_keeper_brief_apart()` (`includes/workspace/site_keeper_brief_apart.php`): each data block (`pg_ai_data_block()`) of the user message goes into the answer of one call that is made already, `read_given`. Its place says where it is.
- The blocks `duty`, `voice` and `content rules` stay: staff wrote them in the site's settings.
- So a new part of the brief needs nothing but a data block. A text of others put in without one breaks the rule.
- It holds the second check's items, facts and names, the digest's sheet, a flow's values and the keeper's lists.

- A line that begins as a block does and could not be read counts as one that never closes: it and all after it go into the answer.

## Why is that answer never cut?
- `ws_ai_refusal_shorter()` cuts older tool answers when a request is too long; `read_given` is left whole, as the second check would otherwise judge a change it saw in part.

## And files?
- A PDF is shown on the user's side only, so `read_file` refuses it to the keeper: it names the message and leaves it to a person. Office and text files come as the tool's answer.
- The turn that shows pictures of `view_image` names none to the keeper; the names are in the tool's answer.

Tests: `tests/site_keeper_brief_apart_test.php`.
Related: docs/memory/workspace/site-keeper-reads.md, docs/memory/workspace/site-keeper-second.md
