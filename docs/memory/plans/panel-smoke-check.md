---
name: panel-smoke-check
description: Plan (owner 2026-11-29, after a fatal error on every panel page reached development): the install check signs in and opens the main menu's screens, so such a change stops at the merge train; step SM1
priority: 6
---

## What is asked?
- Owner (2026-11-29): "bugün 2. bozulma oldu bu durum hoşuma gitmiyor". The second one: #12325 landed with every check green, and each panel page that draws the main menu stopped with "Call to undefined function pg_seo_schema_ready()" (#12342).
- A check that opens the panel as a person does, before a change lands.

## Why did no check see it?
- `tools/test.php` runs every test file in one process. `seo.php`, loaded by an earlier test file, was there when the menu's test ran; a file loaded on demand that a real page has not loaded is invisible to a unit test.
- The install check (`tools/check_install.sh`, `workflow/install-check-filter.md`) installs through the real screen on six database servers, on every merge train and push, and stops there: it opens no panel page.

## How is it put together?
- After the reinstallation `check_install.sh` signs in as the administrator it installed with, opens the dashboard, reads the addresses of the main menu's own links (panel screens, with their query) and requests each once with GET.
- It fails on a status of 500 or above, on a body holding "Fatal error" or "Uncaught", and on a new "PHP Fatal" line in the server's log. The failure prints the address and the log's line, so the merging session sees which change to leave out of the train.
- It runs on one database server of the matrix: the others would repeat the same PHP. When the matrix runs stays as it is (every merge train and push; a pull request only when it touches the install paths).

## What must it never do?
- Post a form other than the sign-in; follow a link that acts (sign out, delete, export, a link carrying a token), a link outside the main menu, or the public site.
- Fail on a warning, a notice, a "not found" or a screen whose module is off: only a fatal error stops a train.
- Add a job or minutes to a pull request that skips the matrix today.

## Which step? (red first)
- SM1 (M): the smoke at the end of `tools/check_install.sh`; its pure parts (which addresses of a menu's HTML are opened, what counts as a failure) in PHP with tests. The PR shows it red once on the commit before #12342's fix and green on development. `workflow/ci-workflows.md` and a file of its own in `workflow/` get the rule and how to run it by hand; this file is deleted.

## What is not covered?
- A fault that needs a state or a click: an empty stored value (#12308), a form's save, a role other than the administrator, the visual designer.
- Each test file in a process of its own (`tools/test.php`), which would show a missing `require_once` in a unit test: a larger change, weighed after SM1.
- The smoke on every pull request.

Related: docs/memory/workflow/install-check-filter.md, docs/memory/workflow/ci-workflows.md, docs/memory/ui/main-menu-products-out-of-stock.md
