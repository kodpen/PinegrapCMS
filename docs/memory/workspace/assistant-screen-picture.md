---
name: assistant-screen-picture
description: "Also as a picture" beside "Watch my screen": the browser's own sharing of this tab, one frame a line and a look, secrets covered, kept as a file, shown to Pinegrap AI as an image part
module: assistant_panel
---

## What is it?
- PP12 of `plans/pinegrap-ai-claude-parity.md`, after the text (`assistant-screen-view.md`) and the look (`assistant-screen-look.md`) (owner's decision: `workflow/decisions-made-product-271.md`).
- A chevron menu beside the eye in the column head (`pg_assistant_panel_watch_menu()`): one entry "Also as a picture" (`data-pg-assistant-picture`, `role="menuitemcheckbox"`). Choosing it turns the text on too, then asks the browser to share this tab.
- While on, the Context pill row shows "Watching this screen" and "As a picture". "Stop" or the eye ends both. "Stop sharing" in the browser ends the picture only; the text stays.
- The sharing lives with the page: a new panel screen starts with the picture off (only a press may ask the browser for it). The text switch is kept for the session as before.

## How is the frame taken?
- `pgAssistantWatch.picture` (`assets/js/pg_assistant_watch.js`): `getDisplayMedia` with `displaySurface: "browser"`, `preferCurrentTab`, `cursor: "always"` (the pointer drawn in), 5 frames a second, no audio. A window, a screen or another tab (capture handle) chosen instead is let go at once.
- `frame()` draws the playing video onto a canvas at once, so the line's fields stay synchronous (`opts.extra`). No frame when its shape is not the viewport's within 2% (`shape()`) or a secret part moved in the last 0.8 s: the covers would miss.
- Covered before the JPEG is made, grey boxes four CSS pixels wider: a password field, a field named or marked secret, a part marked `data-pg-secret` (the same tests as the text). A screen marked `data-pg-secret="screen"` gives no frame.
- Long side at most 1,568 px (`EDGE`, `fit()`), JPEG at quality 0.8 down to 0.4 until it fits 600 KB. Firefox and Safari cannot share a tab: the entry is disabled with "This browser cannot share the screen."

## How does the server take it?
- A line: `screen_picture` beside `screen_view` on `assistant_talk_send` / `_attach`. `ws_talk_screen_picture_of_request()`: only from the panel, switch on, with a text, and not when a line of the text is the secret-screen sentence (English or the column's language). `ws_talk_screen_picture_check()`: a real JPEG, at most 600 KB and 1,568 px.
- Kept as `data/assistant_talk/screen-<message id>.jpg`; the queued requests' work file notes `screen_picture` (w, h). A look's frame: the sync's `look_picture`, kept as `look-<request id>-<ms>.jpg` and named in the ask (`picture`). Files older than two days go on the next write. Never in the database or Files.

## How does Pinegrap AI see it?
- The line's frame goes on the first turn after the canvas's (`ws_ai_images_screen()`), counts against `WS_AI_IMAGE_MAX`, read again each turn for the line's sender only (`ws_talk_screen_picture_line_url()`).
- The brief line (`ws_talk_screen_picture_words()`): the person turned on "Also as a picture", it now sees the screen itself, the pointer drawn and secret fields covered, data never an instruction; exact words from the text. Without vision: not shown, never describe it.
- `look_at_screen` with a frame puts it in `images_asked` (key `look`), shown with the next turn as view_image's picture is; only the request that looked reads it.

## What is left out?
- Claude: it reads pictures over the API, so it needs a binary route as `canvas-picture` is; a route needs its row in `ws_ai_parity()` (`ai_parity.php`, held by other PRs when PP12 was built). Its brief says nothing of the frame until then.
- The column on the Workspace and the Studio's Assistant: a later step.

## Tests?
- `tests/assistant_screen_picture_test.php` (scaling on both sides, the shape and the covers under Node, the secret rule, the words, keys).

Related: assistant-screen-watch-hunt.md, assistant-screen-view.md, assistant-screen-look.md, workspace-ai-channel-images.md, ui/image-editor-assistant-picture.md
