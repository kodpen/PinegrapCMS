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

## What was left?
- Open `bug` issues: #22616 (a cleared colour), #22617 (a radio group in two forms), #22618 (a second tab), #22619 (rows with one label).

Related: assistant-screen-fill.md, assistant-screen-fill-writer.md, assistant-screen-fill-product.md
