---
name: data-view-widget-look
description: The Data widget's chart colours taken from the design's Bootstrap tokens (dark page, dark section, dark mode), what "Colours" keeps, and the number and date form taken from the page's language
module: data_view
---

## What colours and number form does it take?
- A chart is drawn on the data layer's light palette, then each palette colour is written with a style from the design's Bootstrap tokens (`pg_data_view_paint()`): words `--bs-body-color`/`--bs-secondary-color`, grid and baseline the border colours, the automatic series primary, success, warning, danger, info, an area's wash a `color-mix()`; the palette colour stays as the attribute and the fallback.
- The ground rectangle is left out, so a chart follows a dark page, a `data-bs-theme` section and the site's dark mode (#16077; before, a white card).
- "Colours" keeps choosing the series: a chosen `#rrggbb` is no palette colour and keeps its own. A table view is a Bootstrap `.table` and takes the page's styles.
- A description without `format` takes the drawn language's (`pg_data_view_widget_format()`: Turkish `tr`, English `en`, any other how that language writes 1234.56, read by `pg_image_draw_data_separators()`: "4.500" on a German page), table and chart alike. A date then keeps the English form. On the canvas and the Preview that is the request's language.

## Where is it tested?
- `tests/data_view_test.php`: the chart's token colours and the left-out ground, chosen colours kept, one description drawn under each language.

Related: docs/memory/designer/data-view-widget.md, docs/memory/designer/data-view-widget-panel.md, docs/memory/workspace/data-view.md
