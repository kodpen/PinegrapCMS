---
name: page-trouble-hunt
description: Bug hunt of rage clicks, dead clicks and forms left (2026-12-28), from the visitor's finger to the figure: what was fixed, read clean, left
module: page_trouble
---

## Which area and files?
- `assets/js/pg_clicks.src.js`, `includes/fn/page_trouble.php`, `includes/fn/page_clicks.php`, the beacon in `page_view.php`, `includes/visitors/clicks.php`, `assets/js/style_designer_clicks.js`, `GET /reports/page-clicks` (#22539). The older hunt of the clicks and depth: `page-clicks-hunt.md`.

## What was fixed?
- A form left at a radio button or one of several check boxes kept the picked answer in place of the question.
- A label that repeats what is typed (a slider's figure, a file's name) sent it.
- A search page's heading sent the words the visitor searched for.
- No dead click was counted on a site whose theme has a jQuery click handler on the wrapper of the whole page (the shipped sample theme: it closes the phone menu).
- A form its own check held back, as every form of the visual editor does, was taken for sent.
- Three presses on the arrow of a sideways row, the picture viewer, a calendar or a theme's slider were a rage click.
- With a design's own jQuery on the page the handlers of the software's copy were not seen.
- In Safari a form whose last answer was a box, a slider or a file was not counted by it (no focus there).

## What read clean?
- Phone taps, a disabled button, a link in a new tab, a menu, a dialog, a popover closed by a click beside it, a click on the viewer's picture, a password field (its label alone), a form sent by a script's submit event.
- The clicks and a form left in two requests; the page list, a page's rows and the route's reader give the same sums; the sweep takes the three kinds.
- Cost on 4,000 rows with 12,000 fields: a click 0.01 ms more, 1,000 changes in the page no slower (2026-12-28, Chromium).
- The section at 1440 and 390 px, light and dark, German and Turkish.

## What was left?
- An element that answers at `pointerdown` and changes nothing at the click counts as dead; so does a menu that opens by CSS `:focus-within` alone.
- A form with a field named `method` is never counted: `form.method` is that field. No form of the software has one.
- A form the server refused comes back filled; leaving it then is not counted.
- A picture whose file name looks like a code (`IMG_20240912_143322.jpg`) is kept as `*`; without an alt text such pictures are one row.
