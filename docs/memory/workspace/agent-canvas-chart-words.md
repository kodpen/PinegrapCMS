---
name: agent-canvas-chart-words
description: How the chart canvas operation measures words (wide CJK characters as two) and keeps the plot's room under a wrapped title, subtitle and note; the donut's least size
---

## How wide is a word taken to be?
- 0.56 em a character; a wide character (East Asian Wide or Fullwidth: CJK, kana, hangul, fullwidth forms, most emoji) counts as two, about 1 em (`units()` in `includes/workspace/canvas_chart.php`). Before #16843 a CJK title or edge label ran off the 1200 card.
- The wrap of a title, subtitle or note, the move-in of an edge label under the plot, the donut legend cut, the series legend rows and the tile and sparkline fit all take this count. Latin and Turkish words measure as before.

## What happens when the head wraps into the plot?
- The plot keeps at least 30% of the board's height (200 at least) between its top and bottom. Short of it, the longest of the note, subtitle and title loses its last line (ties: note, then subtitle), and the last kept line ends with an ellipsis. Before #16842 a square board's plot came out upside down.
- A short head is never cut; the series legend is never cut.

## How small can a donut get?
- The head leaves room for half the donut's radius: under a narrow board's legend (two columns past three slices), or beside a wide board's legend, which needs its own height. Then the donut shrinks to the room, never below a quarter of its size, so no radius or font size is negative (#16842).

## What if cut legend labels read the same?
- A donut's legend labels that its cut would leave identical though their words differ (six labels starting "Organic search traffic from …" on a square board) keep the part that tells them apart: the shared start shortened to a third of the room, an ellipsis, then the words from where they first differ, cut again when too long ("Org…Google", "Org…Bing"). Labels cut to different words are cut as before. The two-column legend and the cut stay (#16783).
