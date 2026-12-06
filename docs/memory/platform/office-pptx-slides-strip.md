---
name: office-pptx-slides-strip
description: The width of a presentation preview's slide strip (.office-slides-strip): sized to its content with a stable scrollbar gutter so it never scrolls sideways, rings never cut
---
## How wide is the strip, and why does it never scroll sideways?
- In the column form (a view 48rem wide or more) `.office-slides-strip` is `width: max-content` with `scrollbar-gutter: stable` and `overflow-x: hidden`: its width counts the thumb, its number, the gap, the paddings and the scrollbar's room. Measured with a classic scrollbar: 210 px, 195 px inside, `scrollWidth` equal to `clientWidth` with 3 and 30 slides.
- Its padding is the focus ring's width plus its offset, so the chosen thumb's selected edge and the focus ring are never cut. "Hidden slide" takes its own line with `contain: inline-size`, adding nothing to the width; in the row form it sits beside the picture as before.
- Symptom fixed (#12541): the strip was a fixed `calc(148px + 1.5rem)` (172 px), its content 182 px, so it showed a horizontal scrollbar in Quick Look, the file window, a channel's Preview and Design examples.

Related: docs/memory/platform/office-pptx-slides-preview.md
