---
name: assistant-answer-inner
description: What is taken out of an assistant's answer before it is read (AT5): a card's id (c33), a bare record id, a half sentence taken back, a UTC time; what stays; where the filter runs
---

## What does the filter do?
- `ws_answer_inner_said()` (`includes/workspace/answer_inner.php`) reads an answer once, before it is kept. A card's handle ("c33", "[card d34.1]") becomes the card's title, or goes when it stands alone in brackets; only a handle of a card in the asker's own talk is one, so "c4" of any other meaning stays.
- "(ID: 57)" after a name goes, and `product:57` becomes the record's name where the asker may open it, else its kind. Two ids after the same word stay: there the number tells two records apart.
- A fragment that ends in a dash or dots and is taken back in so many words ("— let me rephrase:", "… düzeltiyorum:") goes. "Correction:" alone is not one: it heads a line. No other sentence is ever taken out.
- "2026-12-26T14:33:00Z", "2026-12-26T17:33:00+03:00" (the form the tools give, `assistant-times-told.md`) and "14:33 UTC" are said in the site's time and Time Format (5:33 PM on a 12-hour site). A line with another time without a zone, and a time that would fall on another day, stay as they are.

## What stays untouched?
- A code block, `code`, a table's formula, an address in or outside a link, a tag; a number or a card's id the person wrote in the request; ids when they asked for an id; UTC when they asked for UTC.
- Every refusal and warning: the lines the server writes ("No proposal stands under this answer.", "Not proposed: …") hold none of these forms (`tests/assistant_answer_inner_test.php`).

## Which answers go through it?
- Pinegrap AI's, a model assistant's and Claude's: a talk, a channel, the Page Design Studio, a note, a task. It is called by `ws_answer_tags_said()`, `ws_ai_note_answer()` and `ws_ai_task_answer()`. No answer is streamed (`'stream' => false`): the person reads only the kept text.
- A message an application posts by itself and a failed request's reason do not go through it.

## What is an assistant told?
- One line of `pg_ai_prompt_rules('assistant')` names the id, the handle and the site's time (short: the system text of Pinegrap AI stays under 6,000 characters, `tests/workspace_ai_step_size_test.php`), so Claude, model assistants and agents read it too.

Related: docs/memory/workspace/assistant-answer-counts.md, docs/memory/core/ai-prompt-rules.md
