---
name: ai-answer-cut
description: An AI answer cut at its length: pg_ai_chat()'s cut key; what "Describe it", the Sketch tool, "Sort it for me" and a flow say instead of "could not be made"
module: site_plan, sketch_ai, document_sort
---

## What is cut?
- `pg_ai_chat()` (`includes/translate/engine_ai.php`) answers `ok`, `text`, `error` and `cut`. `cut` is true when the answer's first choice has `finish_reason` `length`: the model stopped at `max_tokens`, so the JSON in `text` ends mid-way. Read by the pure `pg_ai_chat_answer()`; every failure answers `cut` false.
- Before (#12546): the key did not exist, so a cut answer reached the JSON reader as unreadable and the person saw the same "could not be made" on every try, with nothing saying that asking less would work.

## What does each feature say when it cannot read a cut answer?
- Plan of pages ("Describe it", `pg_site_plan_unread()`): "The answer was cut short: the plan came out too long for this many pages." with `hint` "Try again with fewer pages.", drawn under it on the footer line (`say()` in `assets/js/designer_describe.js`).
- Sketch tool (`pg_sketch_ai_unread()`): "Describe the page" says "… the sketch came out too long. Try again with a shorter description."; "Write the texts" says "… the texts came out too long. Try again with fewer boxes." The editor shows the server's message as it did; `style_designer.src.js` was not changed.
- "Sort it for me" (`pg_document_sort_unread()`): "… there was too much to sort at once. Try again with fewer sections.", after "The sections are as they were."
- A flow from a description (`ws_flow_ai_sketch_draft()`): "… the flow came out too long. Try again with a shorter sentence that asks for fewer steps." A cut unreadable answer is not sent back for the second try: the retry carries the whole conversation and would be cut again.
- An answer that is not cut keeps each feature's old sentence.

## How much room does the plan of pages ask for?
- `site-plan-request.md` owns the number (`pg_site_plan_room()`).

## What was not shown?
- No live run: that a cut was what failed in the report behind #12546 is not proven. Unit tests cover `cut` on stand-in answers, the room and each sentence.

Related: docs/memory/designer/site-plan-request.md, docs/memory/designer/sketch-ai.md, docs/memory/designer/document-sort.md, docs/memory/workspace/workspace-flow-ai-start.md, docs/memory/ui/ai-write.md
