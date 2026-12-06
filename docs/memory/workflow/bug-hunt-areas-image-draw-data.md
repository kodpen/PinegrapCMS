---
name: bug-hunt-areas-image-draw-data
description: The second bug hunt of the server's canvas data layer (image_draw_data.php, 2026-12-06): three port faults fixed (a final line break, non-ASCII digits, Math.round), what was left and why
---

## Which area was hunted?
- `includes/fn/image_draw_data.php` read line by line against the model's DATA section (`assets/js/pg_image_editor_model.js`: `dataCheck()` to `dataMarks()`) and `dataMarksOf()` in `pg_image_editor_data.js`; each suspected difference run under Node and PHP. The first hunt of this area: `bug-hunt-areas-canvas-data-layers.md`.

## What was fixed?
- A colour or column id ending in a line break (`"#aabbcc\n"`) passed the server's check, as PCRE's `$` allows one final `\n`; the browser refused the layer. Through `canvas_data_write.php` an agent's canvas could save a colour the browser then drew as an empty board. Now the `D` modifier.
- A cell of Arabic-Indic or other non-ASCII digits (`١٢`) was a number on the server (PCRE's `\d` under `/u`) and read as 0; the browser keeps it as words. A plain table showed `0`, an average counted it. Now `[0-9]`.
- `pg_image_draw_data_js_round()` was `floor(n + 0.5)`: 0.49999999999999994 went to 1 and odd whole numbers above 2^52 went up one, so a plain table cell near 45 trillion lost a cent against the browser. Now the exact fraction is compared.

## What was left, and why?
- Lengths and cuts in UTF-16 units (`fit()`, a cell's 80, the legend's step) and label order by UTF-16 units: they differ only with letters outside the Basic Multilingual Plane, which the server never draws (`pg_image_draw_text_plain()`), so the document waits for a browser anyway.
- A table id written as `"0x1A"` or with a no-break space: `Number()` takes it, the server refuses it; no caller writes one.
- The more-rows note replaces every `%d` on the server, the first in the browser; each translation holds one.
- On PHP 7.1 and 7.2 `mb_strtolower()` maps `İ` simply, so a label sort can differ from the browser there; PHP 7.3 and later match.

## What read clean?
- Every kind's layout, the axis, the donut, the plain table, the legend over and under, sizes, limits, the fallback of a refused description, the words given to an unread or refused table.
