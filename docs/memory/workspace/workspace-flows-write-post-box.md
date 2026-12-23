---
name: workspace-flows-write-post-box
description: The flow box "Write a post" (kind write_post, flow_post_box.php): settings, rights, what the model reads and answers, draft or live, one post a run, how it is held back
---

## What is it?
- Step kind `write_post`, "Write a post", in `includes/workspace/flow_post_box.php` (prefix `ws_step_post_box_`): Pinegrap AI writes a post in one of the site's post homes (`workspace-ai-post-tools.md`), a draft by default. The decision: `workflow/decisions-made-product-310.md`.
- Settings (`ws_step_post_box_normalize()`): `home` (its id; negative for a folder of article pages; 0 = the site's only one), `prompt` ("What about", takes values), `publish` (off; only true, 1 or "1" turns it on), `closes_in` (as Ask Pinegrap AI).
- Values: `title`, `link` (the panel's screen of the post, a whole address), `address` (public, empty while it is not live), `live` 1/0, `post_id`. Outcomes done, failed.

## What is refused, and when?
- At publishing and again as it runs (`ws_step_post_box_check()`): no instruction; Pinegrap AI not set up; its key without the permission; no home the person may write in; more homes and none chosen; the chosen one gone or not theirs. With the switch on also: no home chosen, no public page showing its posts, no Status option that publishes, a required picture (the box gives none), no right to publish there.
- The switch never follows "the only home": a home made later must not go live unseen.
- The run's starter needs the same rights as the flow's publisher (`ws_step_starter_refusal()`): writing there, and publishing with the switch on. Asked again after the model answered, right before the post is written, with role and team place read afresh (`ws_step_post_box_viewer()`; `ws_rights()` keeps them for the request). A form's home has one right for both, as on Add Submitted Form; a folder of article pages asks `page_publish` too.

## What does the model read, and what may it decide?
- It waits, is called and asked again as the Ask Pinegrap AI box (`workspace-flows-ai-box.md`, `workspace-flows-ai-box-tries.md`): the same key `ai:<step>`, queue, hourly look, deadline and tries.
- One call with no tools: the instruction, the home's fields, its newest live posts (read by read_posts' code). Values are not written into the instruction: `[value 1]` stands there and what it holds is in a data block (`ws_step_post_box_parts()`), so a visitor's words are never part of the order.
- The answer is JSON `values` by field name, with a title and text in any long field, and nothing else is read from it: home, status, completeness and the switch come from the box alone. Unknown fields, the Status field, uploads, signatures and rows fields are dropped.

## How is it written, and only once?
- `ws_ai_posts_save()`, the writer of draft_post: `forms.submission_create`, or the new page change for article pages (then `page_publish` with the switch on). Live: `complete` true and the Status field's first option that publishes.
- Before the write one conditional UPDATE turns the waiting step's `effect` from `ai:<step>` to `began:write_post`; two requests with an answer each: the second finds it taken and writes nothing. A request that died after that mark fails the box at the look ten minutes on ("may have done its work"), never writes again.
- A write the route refused (4xx) wrote nothing: the mark is taken back, the refusal is told to the model at the next call, a minute later.
- A record complete but not shown by its page is done with `live` 0, its sentence saying so. An article page saved but not published fails the box and names the draft. A run cancelled while the post was written names the post on the skipped box.

## Where is it offered?
- Nowhere yet: `ws_flow_kinds_unfinished()` holds it out of the palette, "Describe it to AI", propose_flow, GET /workspace/flow-kinds and a patch, and `ws_flow_save_check()` refuses a draft that holds it. The step that adds its canvas form takes it off that list.

Tests: `tests/workspace_flow_post_box_test.php`.
