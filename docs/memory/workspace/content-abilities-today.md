---
name: content-abilities-today
description: What an assistant can and cannot do today for a post's cover and for not writing twice on a subject: canvas cover, words by language, 3D drawing, file to post, reading and finding posts (2026-12-27)
---

Read in the code on 2026-12-27, not tried on a running site.

## Can it make a cover whose words are a text layer?
- Yes: `draw_canvas` with `layers` `words` or `split` (`canvas_ai.php`, `canvas_split_words.php`). The default is `one`: the words stay inside the drawing and are not translated.
- The canvas becomes a site picture with the change kind `file`, action create, field `canvas` (`canvas_save.php`). Only `png` keeps its layers; jpeg, webp and avif are flat.
- `POST /files/drawings` does it in one call for an application and counts the words left in the art (`texts_left`); Pinegrap AI has no such tool (owed in `ai_parity_writes.php`).

## Is it drawn in each language?
- The site's translation takes the text layers and the server draws each language (`pg_picture_tr_draw_due()`, `core/picture-text-auto-server.md`).
- Left for an open panel tab: a cover with a picture layer (a photo, a 3D drawing), an effect, a sticker or a missing font (`pg_picture_tr_server_plan()`).
- A picture in a post's upload field waits for translation from its first visit in another language, not from the save.

## Can it be set as a post's cover?
- In two proposals: the `file` is applied, then the change kind `form`, field `files`, takes its id (`change_picture.php`).
- Missing: one step for both. A chain's `step:N` fills only `ids` fields, not `files` (`ws_change_chain_named_fields()`). `draft_post` takes only a file sent to that upload field (`api_form_upload_file_refusal()`), and no tool of the assistant sends one. A home of kind page takes no cover.
- Missing: a check that a picture holds no words in itself. `canvas_check.php` finds only covered and overflowing words.

## Can it draw in 3D?
- Yes in a talk, an open canvas and a channel: `read_3d_guide`, `draw_3d` (`canvas_ai_drawing3d.php`), where `pg_drawing_3d_offered()` says so (licence, not a demo site, the switch on Connections). `ws_canvas_ai_drawing_closed()` gives the reason when shut. The Studio draws it with `draw_picture`.
- Missing: a task, a note and a flow's job (owed in `assistant_windows.php`).

## Can it know what the site has already written?
- `read_site_content` does not exist. `read_posts`: the newest 5 live posts of one home, their headings, counts and first 200 characters. `search_records` type `form`: the title, code and form name, 10 results, never the body. `read_site` kind `pages`: page names and titles. `read_page_as_visitor`: one page's text.
- The visitor search index `search_items` (title, description, keywords, content, FULLTEXT; `pg_search_index_match()`) is read by no assistant tool and no API route.
- No summary or key words are kept for every content (a page has `search_keywords`, a collection may have a `summary` field), and nothing finds the nearest ones.

## Does it look for the same subject before it writes?
- No. `propose_change` says to check that a new record is not there already; `draft_post`, `find_post_homes`, the MCP prompt `blog_post` and its skill do not, and no check compares titles.

Related: docs/memory/workspace/workspace-content-rules.md, docs/memory/workspace/workspace-ai-post-tools.md
