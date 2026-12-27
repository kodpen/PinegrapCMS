---
name: studio-assistant-browser-check
description: The browser check of an Assistant proposal (SA8): the runner in the Studio's hidden Preview frame, what it tries, what never leaves the page
module: designer_ai_browser
---

## What runs the check?
- `assets/js/designer_ai_check.js` (`window.PgAiCheck`), loaded with part `ai` before `designer_ai.js`. A script, no model. No browser runs on the server: it runs in the person's own Studio window.
- The page is the one the Preview draws: `_sdAiBridge().previewDoc(tree)` generates it from the proposal's tree (`_sdPreviewDocHtml(…, other)`, `generateHTML(…, treeOverride)`) and asks `preview_widgets` for its system widgets. The tree comes from `ai_check_tree` (`pg_design_ai_browser_tree()`): the proposal's ops run on the tab's tree, nothing written.
- A palette block or My library entry a proposal places (`place_component`) is built by the editor on Apply, so it is not in the checked page.
- The frame: an iframe 1280 px wide, off screen and see-through, `sandbox="allow-scripts allow-same-origin allow-forms"` (no top navigation, no pop-up). Removed after the run.

## What does it try?
- With steps (`cleanSteps()`): `press`, `type`, `wait`, `read`, `seen`, `console`, each a selector (200 characters) and a time (100 ms to 10 s, 3 s unset). A `wait` with no selector only waits.
- Without steps: every seen control once, in this order: menu (`.navbar-toggler`, dropdown), tab, accordion (`.accordion-button`, collapse), dialog (modal, offcanvas), slider (`[data-bs-slide="next"]`). A press passes when the control's or its target's state changed (`stateOf()`: aria-expanded, classes, display, the carousel's active item); a menu, a section or a dialog is put back after.
- A tab is also a `role="tab"` and a link or button of `.nav-tabs` / `.nav-pills` that leads to no page and no anchor; one that is already open is not judged.
- Then each seen form is submitted as drawn (`requestSubmit()`): refused by the browser's validation, or "can be sent empty" (a line, not a problem). Then the frame is made 390 px wide and the outermost elements past its right edge are named (`measureWide()`; inside a scroller, `position: fixed` and hidden ones are not).
- At most 40 steps and 60 s a run (`LIMITS`); a run cut off says so.

## What never leaves the page?
- The hook written as the head's first script (`withHook()`): a `submit` is stopped in the capture phase after the browser's own validation (also the page's own submit handlers), a link to an address that is not `#…` is not followed, `window.open`, `alert`, `confirm`, `prompt` answer nothing.
- The same hook keeps the Console's rows and failed loads apart from the editor's, as `designer-canvas-console-capture.md` measured: the four console calls, `error` (capture phase: a failed script, sheet or picture), `unhandledrejection`, `PerformanceObserver` statuses of 400 and up. Its own frames are named `__pgaicheck.js` and left out of a row's place.

## Tests?
- Run by hand, not in CI: `node tests/js/design_check_tabs.js` (Playwright): dead and working tabs, a pills menu, tabs of a script.

## Where do the result, the card and what is left stand?
- `studio-assistant-browser-result.md`.

Related: docs/memory/designer/studio-assistant-browser-result.md, docs/memory/designer/designer-canvas-console-capture.md, docs/memory/designer/designer-live-preview.md
