---
name: workspace-flows-write-post-model
description: What the flow box "Write a post" sends the model (fields, choices, formats, newest posts, values as data) and what of its answer is read
---

## What does the model read, and what may it decide?
- It waits, is called and asked again as the Ask Pinegrap AI box (`workspace-flows-ai-box.md`, `workspace-flows-ai-box-tries.md`): the same key `ai:<step>`, queue, hourly look, deadline and tries.
- One call with no tools: the instruction, the home's fields, its newest live posts (read by read_posts' code). Values are not written into the instruction: `[value 1]` stands there and what it holds is in a data block (`ws_step_post_box_parts()`), so a visitor's words are never part of the order.
- With each field: `format` (`api_form_field_format()`: dates, times, durations, `decimal`, e-mail) and, for a category, product or page field, `choices` as value and label, 60 at most (`ws_step_post_box_choices()`), none of a form the publisher cannot open; an answer by label becomes its value. It is told the field the site orders the posts by.
- A title or another one-line text is written without tags and entities (`ws_step_post_box_line()`).
- The answer is JSON `values` by field name, and nothing else is read from it: home, status, completeness and the switch come from the box alone. Unknown fields, the Status field, uploads, signatures and rows fields are dropped.

## Which fields must the answer fill?
- `ws_step_post_box_needs()`: a plain form with required fields decides by them, so its long field may stay empty (nothing after the box asks for one). A blog, a collection, a folder of article pages and a form that requires nothing need a title and a text in any long field: an article without its text would go live empty.
- The model is told before it writes: such a field is marked `required`, and of several long fields a rule names them, one to be filled.
- An answer that lacks one is asked for again a minute later (`WS_STEP_POST_BOX_AGAIN`), and the box and the next request say "The answer left “Text” empty, and the post needs it." (`ws_step_post_box_missing()`). "could not read" is said only of an answer that is no JSON or fills no field.
- A plain form's draft with a title and a text is taken though a required field is empty; live, the site refuses it with that field's name.

## What did that fix?
- #22799: a form with required text boxes and one optional text area lost every answer that left the text area out, was asked again in an hour with the same words, and said "could not read". Test: `tests/workspace_flow_post_box_missing_test.php`.

The box itself: `workspace-flows-write-post-box.md`. Tests: `tests/workspace_flow_post_box_hunt_test.php`.
