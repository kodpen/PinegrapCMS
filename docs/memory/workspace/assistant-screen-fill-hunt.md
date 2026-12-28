---
name: assistant-screen-fill-hunt
description: Bug hunt of the assistant filling the open panel form (2026-12-28, #22611): what was looked at, the eight faults fixed, what read clean, what was left as issues
module: assistant_panel
---

## What was read?
- `includes/workspace/ai_screen_fill.php`, `ai_screen_fill_claude.php`, `assets/js/pg_assistant_fill.js`, and the part of `product_builder.js` a fill uses. Run in a browser on a made-up form and on Add Product, Edit Product, Add Contact and Add Calendar Event of a sandbox, the answer a stand-in.

## Which faults were fixed (#22611)?
- What the person typed while the values were written was overwritten, and Undo wiped it.
- An older value of the same answer went over what the person changed before the later look.
- With a row taken away or added, a repeated field's value went to the row beside it.
- A number mask changed the value silently (12,5 to 125, 150 to its most of 100), and the card called it filled.
- Undo left a field on another tab as it was.
- After twelve more lines Undo put nothing back and the card turned to "Nothing was filled".
- A second answer was refused as "you changed it meanwhile" for what the first one wrote.
- A fill and the follow of a record at once left the page unable to send a form by script or open a window.

## What read clean?
- Which screens and fields are closed, in the server and in the browser; the check of Claude's `fill` and its order of writing; the report.
- Dates and `1.234` for a two-decimal money box: refused, not guessed, on purpose. The field's own AI mark, the variants, rich text and Undo of them.

## What was left, and how was it closed (#22778)?
- #22616: a cleared colour or slider wrote black or the middle; clearing one is refused. #22617: a radio group whose name another form uses was told as single fields; it is one a form.
- #22618: a second tab kept "Nothing was filled"; the writing tab tells it. #22619: rows with one label read alike; the label carries its row (`assistant-screen-fill-rows.md`).

## How is it tried on a sandbox with no licence?
- A made-up key and a copy of `tools/pinegrap_ai_stand_in.php` that calls `fill_screen` with chosen values, then `answer`; set `WS_AI_ENDPOINT`, `PG_VENDOR_API_URL` and `CURL_CA_BUNDLE` in `data/config.php` to it, so nothing leaves the machine. The queue place screen has day rows and service rows.

## What else is known?
- The "Context" figure of the column does not count the list of fields.

Related: assistant-screen-fill.md, assistant-screen-fill-writer.md, assistant-screen-fill-product.md
