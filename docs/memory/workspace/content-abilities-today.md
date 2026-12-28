---
name: content-abilities-today
description: What an assistant can and cannot do today for a post's cover and for not writing twice on a subject: canvas cover, words by language, 3D drawing, file to post, reading what the site says
---

Read in the code on 2026-12-27 and 2026-12-28, not tried on a running site.

## Can it make a cover whose words are a text layer?
- Yes: `draw_canvas` with `layers` `words` or `split` (`canvas_ai.php`, `canvas_split_words.php`). The default is `one`: the words stay inside the drawing and are not translated.
- The canvas becomes a site picture with the change kind `file`, action create, field `canvas` (`canvas_save.php`). Only `png` keeps its layers; jpeg, webp and avif are flat.
- `POST /files/drawings` does it in one call for an application and counts the words left in the art (`texts_left`); Pinegrap AI has no such tool (owed in `ai_parity_writes.php`).

## Is it drawn in each language?
- The site's translation takes the text layers and the server draws each language (`pg_picture_tr_draw_due()`, `core/picture-text-auto-server.md`).
- A job gives the words in each language itself as it draws (`words_in`, `workspace-flows-assist-picture-languages.md`).
- Left for an open panel tab: a cover with a picture layer from a file visitors may not open, an effect, a sticker or a missing font (`pg_picture_tr_server_plan()`).
- A picture in a post's upload field waits for translation from the save of a complete record (`core/picture-text-record-rows.md`).

## Can it be set as a post's cover?
- Yes, in one card: `canvas:<message id>` in the change kind `form`, field `files` (`post-cover-from-canvas.md`). `draft_post` takes only a file sent to that upload field and answers with the road to a cover. A home of kind page takes none.
- Letters that are pixels or outlines in a picture are not found; texts of a drawing are counted.

## Can it draw in 3D?
- Yes in a talk, an open canvas and a channel: `read_3d_guide`, `draw_3d` (`canvas_ai_drawing3d.php`), where `pg_drawing_3d_offered()` says so (licence, not a demo site, the switch on Connections). `ws_canvas_ai_drawing_closed()` gives the reason when shut. The Studio draws it with `draw_picture`.
- Missing: a task, a note and a flow's job (owed in `assistant_windows.php`).

## Can it know what the site has already written?
- Yes: `read_site` kind `site_content` and `GET /site-content`, title, address, summary and key words from the visitors' search index (`site-content-reading.md`). `read_page_as_visitor` gives one page's text.

## Does it look for the same subject before it writes?
- `draft_post` and `find_post_homes` do (`site-content-look.md`); a new record or page proposed on a card is not held.

Related: docs/memory/workspace/workspace-content-rules.md, docs/memory/workspace/workspace-ai-post-tools.md
