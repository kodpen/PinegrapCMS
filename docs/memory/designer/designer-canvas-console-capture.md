---
name: designer-canvas-console-capture
description: Measured 2026-12-05 on the real editor: how the canvas page's console calls and errors are caught apart from the editor's, what no page is told, how a line runs on the canvas
---

## Why did an earlier try show the browser tab's errors?
- The canvas is a window of its own: its own `console` object, its own `error` and `unhandledrejection` events. A hook on the designer window sees the editor's errors and none of the canvas's.
- Measured (Edge, an unsaved new design, hooks set on `#sd-canvas-iframe`'s `contentWindow`): everything below reached the canvas hooks and nothing of it the designer window.
- The other way too: an editor listener bound to the canvas document that throws, an editor timer that throws and the editor's own `console.warn` reached the designer window only.

## What is caught, and with what?
- `console.log`, `info`, `warn`, `error`: wrap the canvas window's four functions and call the original. The caller's place is the first frame of `new Error().stack` that is not the hook.
- An uncaught error, also one thrown later in a timer: `error` on the canvas window gives message, file, line. A refused promise nobody handles: `unhandledrejection`.
- A script, a stylesheet or an `<img>` that fails to load: the same `error` listener in the capture phase, the event's target is the element. One with an empty address (`<img src="">`) fires it too, asks for no file and is left out, here and in the Assistant's check.
- The status (404) of a script, an `<img>`, a font and an XMLHttpRequest: a `PerformanceObserver` on `resource`, `responseStatus`. A missing font also fires `loadingerror` on `document.fonts`.

## What is no page told?
- A missing background picture a stylesheet or a style attribute names: no event, no resource entry (the browser's network log has it). A probe with `new Image()` does tell.
- The place of an error inside a file of another site loaded without CORS: it comes as "Script error.", line 0. With `crossorigin="anonymous"` and the host's header the message and line came whole; the canvas loads its scripts without it.
- The browser's own notices: a CORS or file-type refusal, a deprecation. A `fetch` answered 404 is no error unless the script makes it one.

## Where must the hook stand?
- As the first script the canvas document is written with, beside the motion shim (`_sdInitCanvasDoc()`). A hook set on the window later is lost with it: after the Animations switch replaced the document (`_sdCanvasRealmReset()`), marks set on the old window were gone.
- An inline script has no file name (its rows read ":3"). Ending its text with `//# sourceURL=slider.js` gave `slider.js:3` in the error and in a console call's stack.
- The panel's report-only script policy fires `securitypolicyviolation` on the canvas for every file outside its list: take only `disposition === 'enforce'`.

## How does a line run on the canvas?
- `canvasWindow.eval(code)` (the window's own eval): `this` and `document` are the canvas's; a `var` or a bare assignment stays for the next line and never reaches the designer window; the value comes back.
- A `let` or `const` in an eval is gone with it; put on the page as a script element it stays for the next line.
- An error it throws is the canvas realm's: `instanceof Error` of the editor is false, test against the canvas window's `Error` or read `name`. A promise it returns can be awaited by the editor.
- What a line starts and that fails later (a timer) arrives through the hooks as any error of the page.
- Under a script policy without `'unsafe-eval'` (the canvas takes the designer page's policy) eval and `Function` throw `EvalError`. A script element still runs: an expression's value comes back through a holder on the canvas window; a statement runs without a value. A syntax error then arrives as an uncaught `SyntaxError` on the canvas.

Related: docs/memory/designer/designer-canvas-design-assets.md, docs/memory/designer/designer-bottom-panel-drawing.md
