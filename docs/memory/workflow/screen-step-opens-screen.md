---
name: screen-step-opens-screen
description: Working rule (owner 2026-11-29): a step that changes a panel or Workspace screen opens it on a sandbox before the ready label; the PR's "Screen check" names the widths and states
---

## What is the rule?
- A step that changes what a panel or Workspace screen shows (its markup, a stylesheet, panel JavaScript, the main menu, the header) opens that screen on a sandbox before it labels its PR `ready`: `bash tools/setup_sandbox.sh`, then the browser or `tools/screenshots/shoot.js` (`ui/panel-screenshots.md`).
- At 1440 and 390 px, in the plan's sample and in the states nobody drew: nothing at all, all read or all done, one row of each kind the screen can hold, the longest name.
- A part every screen carries (the main menu, the header, the bell, markup from a shared helper): two more screens that are not the step's own, the dashboard and one screen of another module. Such a part runs where the step's own module is not loaded.
- A fault is also what the eye does not see: "Fatal error", "Warning:" or "Notice:" in the page's HTML, an error in the browser's console.

## What does the PR carry?
- "Screen check": one line a screen, with its address, the widths, the states and what was seen. A PR that changes no screen writes "none:" and why.
- No picture is committed, and none goes to the architect or the owner for a yes: no step waits for anybody's look (`screen-described-in-plan.md`). The look is the worker's own.

## What when the sandbox does not start?
- The PR stays a draft with the failing output under "Could not verify"; its coordinator gives the look to a session whose sandbox runs. A screen step is never labelled `ready` unseen.

## Why?
- Owner (2026-11-29, in the architect's window): "işçiler ekran görüntüsü ile düzen oluşturuyorsa sandbox kurup görecek diye bir kural var mı yok mu? bu nasıl atlanır?" Told what follows, he had the rule made and added `screen-step-fixes-what-it-meets.md` to it.
- There was none. Working mode 4 named the sandbox as an exception a worker gives a reason for, so a worker with green unit tests left it out by the rule. The one sentence that asked a screen step to look stood in the architect's file, which no worker opens; the PR template and `tools/check_pr.php` did not ask.
- Symptom (2026-11-28): MB4 (#12325) put a count on the main menu that called a function of a module loaded only by its own list. Its tests were green; every panel page of the owner's site died with "Call to undefined function pg_seo_schema_ready()" (issue #12342, fixed by #12345). Any other panel screen opened once would have shown it.

## What does it cost, and who is spared?
- A few minutes of sandbox setup a screen step. A step that changes no screen stays light (`session-checks.md`).

## What checks it?
- CI: `screen-check.yml` (`tools/check_pr.php --screen-only`, `branch-guards.md`) refuses a PR to `development` that changes a file under `pinegrap/` with no or an empty "Screen check", or adds markup and writes "none" without a reason. It runs again on every body edit. Merge trains and Dependabot skip it; it is a guard against forgetting only.
- The merging session reads what a filled section says, and the file list (`merge-review.md`): a PR that changes a screen and was not looked at is sent back.

Related: docs/memory/workflow/screen-step-fixes-what-it-meets.md, docs/memory/workflow/session-checks.md, docs/memory/workflow/sandbox-and-environment.md, docs/memory/workflow/architect-looks-at-landed-screen.md, docs/memory/ui/panel-screenshots.md
