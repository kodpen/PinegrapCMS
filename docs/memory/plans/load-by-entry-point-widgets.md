---
name: load-by-entry-point-widgets
description: Steps LW1-LW4 of plans/load-by-entry-point.md (owner 2026-12-26, before the release): the widget files leave the general load and are loaded by the door that draws or saves a widget
priority: 7
---

## What is it for?
- Measured while LE5 was built (2026-12-26, a finding: LW1 measures it again): without the widget files a visitor's page with no widget reads 12.73 MB less and a panel screen 10.2 MB less. They are 521 functions in 360 files, and a page that draws widgets loads them back.
- Owner (2026-12-26, agent channel poll 559): "Şimdi, yayından önce". The steps hold the release, and the release waits for one beta that carries them.
- No behaviour changes and no screen is drawn or changed.

## What holds for every step?
- The rules of `plans/load-by-entry-point.md`: no ceiling is raised, the figure of `php tools/measure_load.php` before and after stands in the PR.
- A widget file is loaded by the door that needs it, never asked for with a `function_exists()` guard. A guard met on the way is taken out and its file loaded where a rule of access, consent or money hangs on the call.
- One function loads a family's files from one list; a door names the family, not the files.
- LE5's test reads every call, guarded ones too, and is red for a widget function called from a file whose entry points never load its family.
- About 1,000 product lines a PR, one worker at a time, each from the head after the step before has landed.

## Which steps? (claim as `[plan:load-by-entry-point] LW1 — …`)

- LW1 (M) after LE6: the helpers that other code calls are moved, never copied, into one always-loaded file under `includes/fn/`; the templates get their one load; the loader by widget kind and the test's rule; the eleven families nobody outside calls move as the proof. The list in the PR: each family with its files, functions and megabytes, and every caller outside it.

- LW2 (M each, as many PRs as the list needs) after LW1, in this order: comments, cart and checkout; then account; catalog; the small ones. A page loads the families of the widget kinds it holds where it knows them before it draws; where it cannot, it loads all and the PR says so with its figure.

- The core family goes last, and only if a measured drawn page says it pays: the architect decides on that figure.

- LW3 (S) after the last LW2: the test gets a line of its own, "a visitor's page with every widget kind", with its ceiling; the ceilings of the visitor's page and the panel go down to the measured figure plus 2, on PHP 7.1 and the newest PHP.

- LW4 (S) with LE7, the architect: the figures into `platform/request-memory-limit.md`, this file deleted.

## What does each PR prove?
- A draw of one page with every widget kind of its family and of one page without any, on PHP 7.1 and the newest PHP, in a test.
- On a sandbox: the same page as a visitor, the Page Design Studio with the family's widgets on the canvas, one Site API read and one write of such a widget, and the update from the last beta, since a step that calls a widget function must load it.
- The measured figure for a visitor's page without widgets, one with widgets, a panel screen and a Site API call.

## What is left out?
- A widget's own behaviour, markup or settings.
- The Workspace's files: `ws_parts()` holds them already.
