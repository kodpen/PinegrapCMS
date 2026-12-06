---
name: designer-console-list
description: Page Design Studio bottom panel, the Console tab's list (BP2): the hook in the canvas document, the rows, the filter, Clear, the empty line, the count on the tab, "Page loaded again"
---

## Where does the Console stand?
- A tab "Console" beside "Styles" in the third part's head, in every form of the panel (`_sdBpTab()` keeps `console` in all three). With three parts the head shows the tabs "Styles", "Console"; shut it shows its name. Plan designer-bottom-panel, step BP2 (#13791).
- Its tools row (`#sd-console-tools`): the filter "All", "Errors", "Warnings", each with its count, and Clear (`bi-ban`, the word in its tip). Its list is `#sd-bp-console`, drawn only while it can be seen (`_sdPanelDefer('console')`, painted again by `_sdPanelsFlush()`).
- The tab carries the count of errors in red (`#sd-console-count`, hidden at 0).
- Its rules are their own source, `assets/css/style_designer_console.css` (in `@layer custom`, listed after `style_designer.css`). The script stays in the core: the hook is written into every canvas document as it is created.
- Its line: `designer-console-line.md`; the count outside the tab and the docked form: `designer-console-count.md`.

## How are the page's messages caught?
- `_sdConsoleHook()` is written as the canvas document's first script after the motion shim (`_sdConsoleHookScript()` in `_sdInitCanvasDoc()`), named `pg-console-hook.js` so its frames are skipped in a caller's place. Its helpers `_sdConsoleArgText()` and `_sdConsoleStackFrame()` go in as arguments: the canvas runs the functions' own text, so they read nothing outside themselves.
- It wraps the canvas window's `console.log`, `info`, `warn`, `error` (once), listens for `error` in the capture phase (an uncaught error, or an element that failed to load, with its status from the resource entry), `unhandledrejection`, `securitypolicyviolation` with `disposition === 'enforce'` only, and a font that answers 400 or more (a `PerformanceObserver`). The editor's own console and errors never reach it. The measurements behind it: `designer-canvas-console-capture.md`.
- It posts to `window.__pgConsoleSink` on the canvas, set by `_sdConsoleAttach()` right after `doc.close()`; what came before is queued in `__pgConsoleQ` and listed then.
- The design's inline scripts end with `//# sourceURL=<name>` (`_sdConsoleSourceName()`: the file name, safe characters, `.js`; `inline-<n>.js` without one), so a row reads `slider.js:3`.
- Words the page did not write are the editor's, translated ("Failed to load resource: 404").

## How is a row drawn?
- The level's icon (`bi-x-circle-fill` red, `bi-exclamation-triangle-fill` amber, `bi-info-circle`, `bi-dot`), the message in the code face wrapping inside the part, a count when the same message (level, text, place) comes again right after itself, the file and line at the right (`_sdConsolePlace()`: no folder, query or hash; the canvas document's own lines ":3"; eval code none).
- An object is its JSON cut at 200 characters, an Error its name and message, an element its tag (`<img#hero.w-100>`); a format string's `%s %d %c` are filled.
- Newest at the bottom; the list stays at its end unless the user scrolled up, also when a resize changes the wrapping. It keeps its last 500 rows (`_SD_CONSOLE_MAX`). Clear empties it.
- Empty: "No messages. What this page writes to the console, and its errors, appear here."

## What happens when the canvas document is replaced?
- `_sdCanvasRealmReset()` (the Animations switch, a script change) calls `_sdConsoleReloaded()` first: the rows stay and the row "Page loaded again" is added, never as the first row nor twice in a row. The counts on the tab and in the filter count only the rows after it (`_sdConsoleCounts()`); the filter keeps the reload rows.

## What is tested?
- `tests/designer_console_test.php`: every pure function above and the hook in a stand-in window. Nothing of the list is stored or sent.


Related: docs/memory/designer/designer-bottom-panel-heads.md, docs/memory/designer/designer-canvas-console-capture.md
