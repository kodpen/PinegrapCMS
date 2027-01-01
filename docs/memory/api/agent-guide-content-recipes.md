---
name: agent-guide-content-recipes
description: The guide's recipe content/translated-picture: a banner or cover with words shown translated, for a person and with the tools; the proposal that sets a cover, what no tool does
module: agent_guide_content_recipes
---

## What is the recipe content/translated-picture?
- `includes/fn/agent_guide_content_recipes.php`, sections `order`, `person`, `agent`, `limits`. Why: an agent that renewed a blog article in the browser could not find the order: ground picture, words as text layers, Files, page saved, words translated, each language's picture drawn by itself.
- Under content, not beside the designer recipes: its tools are `files.*` and `translations.*`, which the Studio's built-in assistant, a reader of every designer recipe (`designer/assistant-recipes.md`), does not have.
- Named by start, content (Files line), forms (the record's picture line) and the skill `blog-post`. The panel topic has no room for it (`agent-guide-panel.md`).

## Where does it send a person to translate the words?
- First to the canvas: "Languages", "Texts" on the language's row, "Save texts" (`core/picture-text-languages-texts.md`). Second the Translations screen ("Translate pending"). Tried (#23971).

## What can the tools not do?
- Draw a language's picture or tell its state: no route does; the recipe gives the person `file.canvas_url`, where the Languages list shows it.
- Put a picture on a page: `design_proposals_create` leaves a proposal a designer applies; `design_proposals_apply` takes word changes only.
- Set a cover whose words are translated without a person's press (next part).

## How does an agent set an article's cover whose words are translated?
- By a proposed change, not the form's road: `workspace_changes_propose` with kind `form` (`record_new` for a new record), field `files`, {upload field: id of the file `files_drawings_create` gave}. A person presses "Apply"; the language's picture waits from the record on (`core/picture-text-record-rows.md`).
- A `record_new` is saved for later, so its words are listed once it is completed (`forms_submission_update` with `complete` true).
- Why not `forms.submission_create` / `_update`: a file sent there is an attachment, opened only by who may see the record; a language's picture is an ordinary file of the folder and would open it to others. On purpose.

## When are the picture's words listed for translation?
- At the page's or record's save, or the first visit in another language (`core/picture-text-record-rows.md`). A record sent with `complete` false lists them once it is saved complete, so `translations_strings_list` with group `pictures` is empty until then.
- An article's only when a list or record widget of its form has "Include the contents in translation" on (`translate_records`: on in a new widget of a collection, `designer/widget-translated-by-default.md`; else off, and no tool sets it) and the texts were scanned after that ("Scan for new texts" or `translations_refresh`). An article saved earlier is saved again, or opened in the other language.
- Without the switch nothing is listed and no error is given (confirmed 1, 2026-12-30); the recipe says the same of the article's own texts, and the Translations screen names the form (`ui/translations-screen-records-left-out.md`).

## Were the steps carried out?
- Yes, on a sandbox with the magazine template and Turkish as second language (2026-12-30): a page and an article in the panel, an article over the tools, a cover by a proposed change on a stored and on a new article; the visitor's `/tr/` page showed the `-tr` picture each time.
- Seen there: the structured data (JSON-LD `image`) of the `/tr/` page still names the source cover (confirmed 1, 2026-12-30).
- A language row written straight into `site_languages` is not routed: the languages settings' save fills `config.translation_prefixes`.

## What holds the text to the code?
- `tests/agent_guide_content_recipes_test.php`: tools offered, fields and groups the routes take, and every label in double quotes a text of the panel; quote only screen and button names in it.
