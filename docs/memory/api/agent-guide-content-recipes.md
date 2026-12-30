---
name: agent-guide-content-recipes
description: The guide's recipe content/translated-picture: a banner or cover with words shown translated, steps for a person and for the tools, what no tool does (draw, put on a page, translated cover)
module: agent_guide_content_recipes
---

## What is the recipe content/translated-picture?
- `includes/fn/agent_guide_content_recipes.php`, sections `order`, `person`, `agent`, `limits`. Why: an agent that renewed a blog article in the browser could not find the order: ground picture, words as text layers, Files, page saved, words translated, each language's picture drawn by itself.
- Under content, not beside the designer recipes: its tools are `files.*` and `translations.*`, which the Studio's built-in assistant, a reader of every designer recipe (`designer/assistant-recipes.md`), does not have.
- Named by start, content (Files line), forms (the record's picture line) and the skill `blog-post`. The panel topic has no room for it (`agent-guide-panel.md`).

## What can the tools not do?
- Draw a language's picture or tell its state: no route does; the recipe gives the person `file.canvas_url`, where the Languages list shows it.
- Put a picture on a page: `design_proposals_create` leaves a proposal a designer applies; `design_proposals_apply` takes word changes only.
- Set a cover whose words are translated: an upload field takes over the API only a file uploaded with `form_id` and `field`, an attachment, which is never drawn in a language.

## When are the picture's words listed for translation?
- At the page's or record's save, or the first visit in another language (`core/picture-text-record-rows.md`). A record sent with `complete` false lists them once it is saved complete, so `translations_strings_list` with group `pictures` is empty until then.

## What holds the text to the code?
- `tests/agent_guide_content_recipes_test.php`: tools offered, fields and groups the routes take, and every label in double quotes a text of the panel; so quote only screen and button names in it. A renamed button fails the test.
