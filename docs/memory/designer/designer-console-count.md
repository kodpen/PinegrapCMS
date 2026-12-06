---
name: designer-console-count
description: Page Design Studio bottom panel (BP4): the canvas page's errors counted outside the Console tab, on the shut strip and as "2 errors" in the status bar
---

## Where does the count stand outside the tab?
- All drawn by `_sdConsoleCountsOut()` from `_sdConsoleCounts()`: errors only, never warnings; it goes with Clear and with "Page loaded again". The number is `_sdConsoleCountText()` ('' for none, "99+" past 99), the words `_sdConsoleErrorsText()` ("1 error", "{var:1} errors", '' for none). Since #13857.
- The shut strip, and the docked strip under 992 px, read "HTML · Attributes · Styles · Console" with the count in red beside "Console" (`.sd-bp-shut-console`, `#sd-bp-shut-count`). A press anywhere opens the panel as before; a press on "Console" or its count opens it on the Console tab (docked: the Styles sheet on that tab).
- The status bar shows "2 errors" in red with `bi-x-circle` before Help (`#sd-status-console`), hidden with none; a press opens the panel on the Console tab (`_sdBpOpenConsole()`). On a phone (under 576 px) it is its icon like Help, the words in its tip.
- Its rules stand in `assets/css/style_designer_console.css` beside the tab's.

## Where is the Console under 992 px of window?
- Under 992 px of window (docked: three 28 px strips, the pressed one opens its 52vh sheet) the Styles sheet carries the tabs "Styles", "Console" with the same tools row, list and line.
- The docked panel lays out as three parts (`_sdBpLayoutWidth()` is 0), so the sheet's tabs are only "Styles" and "Console"; HTML and Attributes keep their own strips.

## Why is "Console" a word of the shut strip?
- Board P5 of `designer-bottom-panel-drawing.md`: with the panel shut an error on the canvas page was seen nowhere; the strip and the status bar carry its count so it is noticed without opening the panel.

## What is tested?
- `tests/designer_console_test.php`: the words for none, one and many errors, warnings never counted, the "99+" cut.

Related: docs/memory/designer/designer-console-list.md, docs/memory/designer/designer-bottom-panel-heads.md, docs/memory/designer/designer-status-bar.md
