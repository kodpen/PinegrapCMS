---
name: bug-hunt-areas-canvas-data-layers
description: The bug hunt of the canvas data layers drawn by the server (image_draw_data.php, 2026-12-05): three port faults fixed, the label sort issue, what read clean
---

## Which area was hunted?
- The server's draw of a canvas data layer: `includes/fn/image_draw_data.php` and `tests/image_draw_data_test.php`, held against the model's DATA section (`assets/js/pg_image_editor_model.js`, read only: an open PR held it). Feature: `platform/image-server-draw-data.md`.
- Method: a differential run of the model under Node and the port under PHP over thousands of generated descriptions, rows and boxes, compared mark by mark.

## What was fixed?
- A title was measured in letters, the browser measures UTF-16 units: an agent's title of 61 to 120 emoji passed the server's check (`agent-canvas-data-layers.md`) and the browser refused it, so the layer drew as an empty board. Now `pg_image_draw_data_js_length()`.
- Spaces were PCRE's, not JavaScript's: a figure beside a no-break space counted 0 on the server and its value in the browser, a byte order mark stayed in a title. Now `pg_image_draw_data_js_space()` and `_js_trim()`.
- A number cell in exponent form (1e21, 1e-7) was written out in full where `String()` writes the exponent. `pg_image_draw_data_js_number()` now follows ECMAScript's Number::toString.

## What became an issue?
- #13710: sorting by label is not transitive when number labels mix with digit-led words ("3", "10", "2XL"), so the order follows the table's rows. The fix is in both twins and the fixture.

## What read clean?
- Every realistic description, row set and box gave the same marks to the hundredth: check codes and defaults, grouping, averages, the 24, 50 and donut cuts, sort ties, the axis step for every maximum a series can hold (hundredths), number formats en and tr, every kind's layout, tiny and huge boxes.
- A line chart ending between -0.01 and -0.04 writes "-0" in both twins (the chart rule rounds to tenths); left as is.

## What was not run?
- No Imagick on the test host, so the painting (`pg_image_draw_data_draws()`) was read, not drawn. No caller hands the server a row reader yet, so the three port faults showed only through the agent's check and the tests.
