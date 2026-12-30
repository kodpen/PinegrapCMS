---
name: design-examples-phone-every-language
description: Design examples and the screens copied from it fit 390 and 360 px in every panel language; which look rule lets a long word give way (row title, gathered line, tabs, news pill)
---

## Does the Design examples screen fit a phone in every language?
- Yes, at 390 and 360 px in Turkish, English, German, Spanish and French: the page itself never scrolls sideways (PR #19987). Before it was up to 98 px too wide at 390 and 128 px at 360 (German); English, never reported, 10 and 40 px. The WhatsApp template screen ran 4 px over at 360 in German.
- German words are about a third longer than English ones: a row on a phone is measured in every panel language, not in the one it is written in.

## Which rule lets what give way?
- A row's name in a card (`.pg-card-inner-row > * > .pg-list-row-title`) breaks onto a second line. `.pg-list-row-title` keeps one line and ends in "…", but an ellipsis needs a box: a `<strong>` or `<label>` title inside a plain block is inline, so it ran past the card. Elsewhere such a title takes `d-block`.
- A gathered line (`.pg-gather-line`): the `<span>` between breaks, the end (`.pg-gather-line-end`) stays whole, the start (`<b>`) breaks only past 60% of the line. An older run in the bell keeps one line with "…".
- Tabs in one track that may be long carry `pg-list-seg` beside `pg-seg`: they scroll inside their track; so do the filter segments of "Segmented control and status" (27 px too wide at 390 in German before #23696). `pg-seg-wrap` is for a choice of long labels that may take two lines.
- The people picker (`.ws-pp`) and the WhatsApp template's own value (`.pg-wa-own`) are never wider than what holds them.
- The channel bar's chips lose their words by `fitBar()`; the still example has no script, so a rule hides them under 576 px.
- The news pill (`.ws-news-pill`) stays inside the conversation: the name shortens first, on a narrow conversation the button's word. `width: fit-content` alone keeps a flex box as wide as its longest words.

## And on a wide screen, where the patterns stand in narrow panes?
- The document head's examples (`.pg-doc-head-host`) are about 610 px wide in a 1,440 px window, so the head's phone shape, a window media query, does not come. In German the canvas's row ran 108 px past its card and the page scrolled 67 px sideways. In the example the row now breaks onto a further line once the name is at its smallest; a window's own head keeps one row.
- The taller tabs with a state pill (`.pg-seg-tall`, also E-mail in Site Settings) scroll inside their track; at 1,024 px in German they ran 38 px past the page.

## Which screens are built on these rules?
- Row title: the customer report's rhythm settings. Gathered line: supplier feed pull history, survey results, launch summary, application programme conflicts, delivery problems, lead journey and score, feedback report, the customer drawer of the Workspace. People picker and news pill: the Workspace.
- Pinned by `tests/design_examples_phone_width_test.php`.

Related: docs/memory/ui/phone-width-rows.md, docs/memory/ui/look-design-examples.md
