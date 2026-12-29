---
name: site-keeper-article-fields
description: The closed list of what the Site keeper's assistant fills in an article (site_keeper_article_fields.php): title, summary, text, pictures, categories that exist; every other field is the site's
---

## What does the writer fill, what the site?
- Architect (2026-12-28): a closed list. The assistant of a duty fills the title, the summary, the text, the pictures and categories that exist. Every other field is set by code or left out, its address too.
- A value given for another field is dropped, in a new article and in a changed one. The run's record names the fields ("Left out", log `not_done`, `why` `site_fields`), and `propose_record` tells the assistant.

## What stands there instead?
- A new article: the form's starting value (a headline place, breaking news, the Status), the site's name (`ORGANIZATION_NAME`) under it, no date; its publication fills the Status and the moment (`ws_publish_lay()`).
- A changed article keeps what it has. A change that held nothing else is not kept; a chain one step of which is left empty goes as a whole.
- A translation and a record's files are compared whole when they are written, so there the site's value stays in the change as it was (`ws_keeper_article_back()`). Taken out of "from", every such translation ended as "changed meanwhile".
- A duty has no setting of its own for these: one whose words ask for a headline place does not get it.
- A form that requires another field with no starting value takes no article of a duty: the form's own check refuses it. The step "What may it do?" names the form and the fields before the duty starts (`ws_keeper_article_unfilled_lines()`). A required box with one option ("I wrote this story myself") is not named: it stays empty and stops no article (`assistant-leaves-statement-box.md`).

## How are the fields known?
- `ws_keeper_article_roles()`: title, summary, category and cover by their role (`api_form_field_roles()`) or name; the text is every formatted text, else the first text area; a picture is an upload named as one; `tags` and `topics` are categories. A caption and a credit are not on the list: the source of a picture is written into the text by code.
- The name under it is the field the form's author is read from (`schema_author`), or `byline`, `author`; fields named after it (`byline_photo`) go with it.
- A category is one of the field's choices, else a value a published record of the form holds. Where none exists yet, none is set.

- `ws_keeper_article_site_values()` gives the site's own values of a form's fields, for whoever has to tell them from the writer's.

## Which collections?
- Those with a title and a text. For a duty that may publish after reading the web, any collection: the list is closed there whatever its fields.
- A page a duty makes has none of these fields but its address, which is written from the title.

## Where is it asked?
- At the last look before any change of a run is kept (`ws_keeper_rows_kept()`), which the site's own assistant and an outside agent both pass; a record's translation too.
- Before that for a new article (`ws_keeper_article_call()`, `ws_keeper_article_sent()`), as the form may ask for the name. The record's line is written once the article is proposed. A keeper is not given `draft_post`.

Tests: `tests/site_keeper_article_fields_test.php`.

Related: docs/memory/workspace/site-keeper-publish.md, docs/memory/workspace/site-keeper-articles.md
