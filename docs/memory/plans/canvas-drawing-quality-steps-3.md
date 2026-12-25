---
name: canvas-drawing-quality-steps-3
description: CQ9-CQ11 of plans/canvas-drawing-quality.md: the drawing guide's Illustration part and an add that takes the looks, kerning and weights of a text layer, the font of words left in a drawing
---

## What does CQ9 change?
- The drawing guide (`ws_canvas_guide_text()`) speaks of charts, cards, slides and posts and asks for solid colours. It gets a part "Illustration" written from `canvas-drawing-quality-recipe.md`; "solid colours, no transparency" then names charts only.
- Whoever draws by the guide reads it: the agents' route and MCP resource, `draw_canvas`, the home page's banner (`designer/site-banner.md`). `draw_illustration` (`designer/assistant-page-photo.md`), which has no guide today, gets this part alone.
- The part takes at most 2,500 characters; the PR says what a `draw_canvas` request costs before and after. The "at most 60 elements" `draw_illustration` and the banner ask for becomes 120: the scenes have 64 and 67 without their words.
- It ends with the words apart (CQ3) and with one look at the drawn picture before it is handed over, for a reader that sees pictures.
- An edit's `add` drops a look (`gradient`, `shadow`, `glass`, `texture`, `blend`) without a word. It takes them as `style` does; a field it does not know is refused by its name.

## What does CQ10 change?
- With letter spacing a letter stands at the width of the text before it, so a pair's kerning falls on the letter after the pair (`textLayout()` in the model): in "Tarih" at 52 px, Inter 700, the "a" stands at 32.0 px in place of 26.5. Its x is the width up to and with the letter, less the letter's own.
- An older document with letter spacing is drawn a little closer at such pairs; the PR says so. The server's twin (`pg_image_draw_text_layout()`) adds up single letters and knows no kerning: what stays different is written in `platform/image-server-draw-fidelity.md`.
- Weights 500 and 800 join `TEXT_WEIGHTS`, the font link (`linkFamily()`) and the PHP lists (`canvas_split_parts.php`, `canvas_layer_write.php`, `canvas_styles.php`, `canvas_guide.php`, `image_draw.php`), which then read one function.
- Tried on 2026-12-23 with nine families: Google Fonts answers a list of weights with those the family has, so the comment in `linkFamily()` is out of date. Only a request for one weight the family lacks is refused.

## What does CQ11 change?
- The picture an svg layer is painted from loads no web font: its words fall back to a font of the computer, beside a text layer in the right one. While painting, the face each word names goes into that picture as data, from the file the outlines use (action `font`, `ui/image-editor-outline.md`); never into the document.

Related: docs/memory/plans/canvas-drawing-quality.md, docs/memory/plans/canvas-drawing-quality-recipe.md, docs/memory/workspace/agent-canvas-guide.md
