---
name: studio-assistant-steps-2
description: What steps SA8-SA13 of the plan studio-assistant build: the browser check, the Console by permission, a picture drawn in the Artifact Canvas, the whole site from the tab, recipes, fixing what is found
---

## Where is the list?
- In `studio-assistant-steps.md`, with what SA1 to SA7 change. This file says what SA8 to SA13 build.

## What does SA8 build?
- A runner in `assets/js/designer_ai_check.js`, no model in it: it opens the proposal's page in the Preview frame and runs steps `press`, `type`, `wait`, `read`, `seen`, `console`, each with a selector and a limit of time. Without steps from the assistant it tries every menu, tab, accordion, dialog and slider control once, submits each form empty, and measures what is wider than the phone width.
- It gathers the Console's rows (`designer/designer-canvas-console-capture.md`), failed loads and each step's result, sent back as one tool result. A form is never sent to the server: the runner stops the submit after the browser's own validation.
- A proposal made with no Studio open carries "Not tried in a browser" and "Check it now". At most 40 steps and 60 seconds a run.

## What does SA9 build?
- Tool `console_read`: the Console list's rows, no permission.
- Tool `console_run`: asks "Let the assistant use the Console?" with "For this session", "This time", "No", only of a user `_sdConsoleLineAllowed()` is true for; the grant lives in the page's memory and ends with it; "Take it back" ends it sooner.
- A line runs through `_sdConsoleRun()`; its rows carry the assistant's mark, and "Stop" on the list's head ends the request's run. Never offered to a request over the API.
- Owner (2026-12-11): "console kullanma izni istese?" (`workflow/decisions-made-product-204.md`).

## What do SA10 and SA11 build?
- SA10: tool `draw_picture` for a picture place: a canvas document of the place's size from a chosen or attached file, shapes and text layers (`workspace/agent-canvas-layer-writes.md`), drawn by the server (`ui/image-server-draw.md`) or the person's browser, saved in the design's folder. The card's "Place" writes it as a proposal; "Edit in Artifact Canvas" opens it; a text layer is translated as any canvas picture's.
- SA11: the wide row opens the run of `designer/site-run.md` with the box's text as the brief; the run's line and "Stop" show in the tab. A design with pages asks first: "This adds pages to the design. Nothing is replaced."

## What do SA12 and SA13 build?
- SA12: the guide's designer topic becomes a list of sub-topics (`designer/hero`, `designer/landing-page`, `designer/shop-page`, `designer/forms`, `designer/type-and-colour`, `designer/pictures`), each under the topic limit and in the tested sizes; tool `read_recipe` gives one; the start's link lists them.
- SA13: one request from the findings of the Accessibility view, the publish check, the contrast pairs (`designer/design-style-guide-model.md`) and SA7's and SA8's results: a proposal per page, each finding named in its lines. Screen sizes: the request names the size and the proposal writes that size's values only.

## What is left for a later plan?
- Binding a list to a collection by a sentence; values moved to design variables across a design. Both wait for this plan's close.
