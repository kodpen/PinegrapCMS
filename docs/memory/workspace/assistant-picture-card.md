---
name: assistant-picture-card
description: A picture an assistant draws in a talk (AC3): the talk's private folder, its card, Claude's picture route, a record carrying it copied to a public folder on apply
---

## Where is a talk's picture kept?
- Architect (2026-12-16): every picture drawn in a talk stays in the talk's private folder "Assistant <id>"; nothing a visitor can open exists until a record's change that carries it is applied.
- `ws_talk_picture_draw()` (`includes/workspace/assistant_talk_picture.php`) draws it as the Studio's draw_picture does (`designer/assistant-draw-picture.md`): 1200 × 1200 when no side is asked, the asker's rights; saved with `ws_store_file_bytes()` into the talk's folder and kept as an agent's canvas version.
- A basic user with no edit right anywhere gets "You may not add files, so no picture was drawn." and nothing is saved.
- The request's work file keeps `pictures` (file id, size, pending), the newest 4.

## Who draws it?
- The server where it can, by `pg_picture_drawing_render()` and `pg_picture_drawing_canvas()`, which the writer of a picture into Files uses too: a font file it lacks is fetched first (`platform/image-server-draw-font-fetch.md`). Only the saving is the talk's own (its private folder and upload rules).
- Pinegrap AI: the talk's `draw_picture` (`ws_talk_picture_tool()`, no page or node), routed in `ws_ai_tool_run()` before the Studio's page tools; work row "Drew a picture".
- Claude: `POST /workspace/claude/requests/{id}/picture` (also open to the asker's own session). In a talk it calls `ws_talk_picture_draw()`; in the Studio it draws for the page's element. 422 carries the refusal; 409 when neither a talk's nor the Studio's.
- A picture the server cannot draw is a blank marked pending and waits for an open panel tab of the person (`assistant-background-pieces.md`); the card shows "Drawing the picture…" until then.

## What is its card?
- `ws_talk_extras()` gives each answer `pictures` (`ws_talk_picture_cards()`); `pictures()` in `pg_assistant_cards.js` draws them above the cards, in the panel and the Workspace's talk alike.
- The picture, its name, "1200 × 800, saved to Files" ("Drawing the picture…" while pending), then "Edit in Artifact Canvas" (filled), "Send to channel" (quiet), "Draw again" (ghost, puts "Draw the picture again in another way." in the box).
- Edit opens `view_folders.php?file=N&canvas=1`, Send `?file=N&send=1`: the File Manager's own send dialog with the file chosen; nothing is posted before Send. `ws_library_file()` lets a person send from their own talk's folder.

## How does a record carry it?
- A new product may carry `images` (the other reach fields wait until it is made); `ws_pr_check()` accepts a file of the person's own talk folders beside the picker's files.
- On apply `ws_change_write_product()` first calls `ws_talk_picture_publish()`: each talk picture is copied (bytes and canvas document) to the product upload folder (`config.product_upload_folder_id`), else "Products" under the top folder, found or made public (`pg_top_folder_named()`, `includes/fn/files.php`); the copy's name goes on the product. The original stays.
- Copied with the applying person's folder rights; a refusal is the card's error and nothing of the change is written. `data/assistant_talk/copy-<file id>.json` remembers the copy, so a second apply makes none.
- Why not a public folder at once: a proposal is only proposed; a picture nobody accepted would be reachable by its address, and a refused proposal would leave it there. A later edit of the talk's picture never changes the product's behind the person's back.
- An undone change does not take its copy away yet.

## Tests?
- `tests/assistant_picture_card_test.php`: the tool's arguments, the refusal, the newest pictures, the card's addresses, the copy memo, the folder, the route, the routing, the product check, the panel words.
