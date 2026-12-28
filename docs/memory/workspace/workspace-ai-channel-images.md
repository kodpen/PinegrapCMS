---
name: workspace-ai-channel-images
description: Pinegrap AI sees the pictures attached in a channel (#17190): which go with a request, the limits, the image_url parts, view_image, a model without vision
---

## Which pictures go with a request?
- Those of the asking message (every file sent with it), of the message it answers, and of messages its words name (`<#message:N>`, "message N", "mesaj N").
- At most 4 (`WS_AI_IMAGE_MAX`) per request, view_image's included; only PNG, JPEG, GIF and WebP; only files whose channel the asker may read and that is open to Pinegrap AI, as read_file asks (`ws_ai_file_channel_reached()`). A file the asker may not open is not named at all.

## How are they sent?
- As `image_url` parts with `data:` URLs (`ws_ai_image_content()`): a site address would need a signed-in session. The gateway's router turns them into Claude image blocks.
- Scaled with GD to 1568 px on the long side (`WS_AI_IMAGE_EDGE`), sent as JPEG, or PNG when the file says it has transparency (`ws_ai_image_has_alpha()`). Without GD only a picture already small enough (3 MB at most) goes as it is. One whose pixels do not fit in memory (`pg_image_ensure_memory()`) is "not shown".
- A JPEG with an EXIF orientation (a phone held upright) is turned with `pg_image_apply_gd_orientation()` before its size is worked out: GD drops the tag, and until #17554 the model saw such a photo on its side. Without GD the file goes with its tag and its pixels unturned.
- A 1568 px picture costs about 1,600 prompt tokens; the daily allowance counts it like any other prompt.

## What does the conversation keep?
- `ai_state` keeps only which turn carries which message's picture (`$state['images']`: `at`, `files`), never the bytes. `ws_ai_images_messages()` reads them again, under the asker's rights, each time a turn is sent (`ws_ai_step()`, `ws_ai_final()`).
- The first turn's string stays a string in the state; other code appends to it (`.=`).

## What does the model read about them?
- A channel line of a message with a picture ends `(image: name)` (`ws_ai_channel_context()`).
- The first turn ends with "Pictures shown to you with this turn ..." and one "not shown" line per picture left out, with the reason: no vision, the limit, unreadable.
- Pinegrap AI's brief leaves pictures out of the request's file lines ("You cannot open a file here"); Claude's brief is unchanged (it reads files over the API).

## How is an older picture seen?
- `view_image` (message_id, or `file`: a picture of the site visitors can see, `assistant-picture-texts.md`), offered on a channel request when the model reads pictures: it checks the picture now, and the next turn is a user line naming it with its `image_url` part. Same rights and limits.

## What about a model without vision?
- The gateway's licence answer may carry `ai.vision`; `ws_ai_vision_keep()` keeps it as the config_text row `ws_ai_vision` ('' unknown, counts as yes). With '0', no picture is sent, view_image is not offered, and the lines say "not shown" and that it must not be described.
- A model assistant (model_agents.php) running the same loop is sent pictures once its ability test passed the picture job; the form each provider takes: `model-assistant-pictures.md`.

## What builds on it?
- The Artifact Canvas's picture goes first on the first turn (`ws_ai_images_canvas()`), counts against the 4, and is read again each turn through `ws_ai_image_content()`, not a second builder: `ui/image-editor-assistant-picture.md`.
