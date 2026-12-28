---
name: flow-write-post-box-hunt
description: Bug hunt of the flow box "Write a post" (kind write_post, flow_post_box.php), 2026-12-28: what was looked at, what was fixed, what was left
---

## What was looked at?
- The box "Write a post" from its form on the canvas to the post on the site: `includes/workspace/flow_post_box.php`, the writers in `ai_posts.php` and `ai_post_pages.php`, its rows in the catalogue, the quick setup, drafts, tries, versions and loops, and its form in `workspace_flow.js`.

## What was fixed?
- PR #22647. The chosen place counted as gone when it stood after the twelfth on the site's list: it is read by its id now, and "Where" offers 60.
- A category, product or page field reached the model without its choices, so a form that required one refused every answer: the choices go with the field, and a name given back becomes its value.
- Date and time, time and number fields named no format, and the answer was refused: each says the one it takes.
- The site's refusal was forgotten when the next call failed, so the model repeated its mistake: it is kept until a post is written.
- A post without the date the site's list is ordered by stood last: the model is told that field.
- A title with tags or entities was written with them: one-line text is made plain.

## What read clean?
- An address already used, one post a run after a cut or a second answer, the wait and the hourly look, no endless asking after a refusal.
- Rights and the account read again before the write; a required picture or a Status without a publishing option refused at publishing with the switch on.

## What was left?
- "Where" shows at most 8 folders of article pages and 60 forms, a chosen one is found regardless; ordinary options are cut at 25 (`WS_AI_POSTS_OPTIONS_MAX`), choices at 60.
- A required reference field with nothing to choose, or whose form the publisher cannot open, is asked about until the deadline.
