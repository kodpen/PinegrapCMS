---
name: design-template-loop-text
description: The loop text test (TG8): inside a listing's loop a paragraph, heading, link or span of six words or more needs a text binding; the known list (12 entries, 6 templates) may only shrink
---

## What does it check?
- `tests/design_template_loop_text_test.php`, over every `includes/design_templates/*.php`: each widget's tree (`widgets[*].tree`), with the shared parts placed in it read as part of it. A starter widget (`'tree' => 'starter'`) is not read.
- Inside a `loop_area` (the main loop or a sourced list, [[widget-lists]]), a paragraph, heading or link content node, or a `p`, `h1`-`h6`, `a` or `span` semantic node, whose own `text` has six words or more and no `_bindings.text` is refused: its sample is printed for every row.
- Found on Bike Shop (#17102, [[design-template-bikeshop-trial]]): every product card showed the first product's description.
- A failure names the template, the widget, the node's path and the text.

## Why six words?
- A word is a piece holding a letter or a digit, after tags are stripped ("S · M · L" is three words).
- The longest labels in the shipped loops have four words: "Read on Google Maps", "Give to This Campaign", "Meet All the Members", "years in the trade". The shortest sample sentences six: "Two adults at the same address", "Every seat on the ground floor". No loop text has five.
- Four-word sample texts pass unseen ("Ages 18 to 64", "Renews until you cancel."); a lower count would refuse the labels. The architect's look after a template lands catches those.

## What is on the list?
- `_test_dtlt_known()`, keyed "template|widget|first six words", `_test_dtlt_known_start()` 12 (16 when the test came in; Bike Shop's bike, part, accessory and voucher catalogs left with #17118). All but one are a catalog card whose paragraph is one product's description:
- Bike Shop (1): `home_bikes`, the line "Frame sizes S · M · L · XL" built from the template's `$frame_sizes` and printed on every bike row, whatever the bike's own sizes. #17118 bound the card descriptions but left this span.
- Theatre (4): ticket, gift card, gift and Friends catalogs. Museum (2): membership and gift catalogs. Skiresort (2): season pass and rental catalogs. Veterinary (2): plan and care catalogs. Planetarium (1): membership catalog.

## How does a template leave the list?
- Bind the text (`'_bindings' => array('text' => '<token>')`, e.g. the product's short description), or cut it to a label of five words or fewer. The test then fails with "is no longer printed: take it off": the same PR removes the entry and lowers `_test_dtlt_known_start()` to the new count. Nothing is ever added; a new template is on no list.

Related: docs/memory/designer/design-template-widget-map-test.md, docs/memory/designer/design-template-sample-pictures.md, docs/memory/designer/design-template-brief.md
