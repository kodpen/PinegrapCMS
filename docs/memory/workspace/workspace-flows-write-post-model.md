---
name: workspace-flows-write-post-model
description: What the flow box "Write a post" sends the model (fields, choices, formats, newest posts, values as data) and what of its answer is read
---

## What does the model read, and what may it decide?
- It waits, is called and asked again as the Ask Pinegrap AI box (`workspace-flows-ai-box.md`, `workspace-flows-ai-box-tries.md`): the same key `ai:<step>`, queue, hourly look, deadline and tries.
- One call with no tools: the instruction, the home's fields, its newest live posts (read by read_posts' code). Values are not written into the instruction: `[value 1]` stands there and what it holds is in a data block (`ws_step_post_box_parts()`), so a visitor's words are never part of the order.
- With each field: `format` (`api_form_field_format()`: dates, times, durations, `decimal`, e-mail) and, for a category, product or page field, `choices` as value and label, 60 at most (`ws_step_post_box_choices()`), none of a form the publisher cannot open; an answer by label becomes its value. It is told the field the site orders the posts by.
- A title or another one-line text is written without tags and entities (`ws_step_post_box_line()`).
- The answer is JSON `values` by field name, with a title and text in any long field, and nothing else is read from it: home, status, completeness and the switch come from the box alone. Unknown fields, the Status field, uploads, signatures and rows fields are dropped.

The box itself: `workspace-flows-write-post-box.md`. Tests: `tests/workspace_flow_post_box_hunt_test.php`.
