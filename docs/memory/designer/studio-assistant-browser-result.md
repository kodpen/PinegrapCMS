---
name: studio-assistant-browser-result
description: The browser check's result (SA8): kept on the proposal, the tool result an assistant reads, the card's line and "Check it now", when it runs by itself, what is left
module: designer_ai_browser
---

## Where is the result kept?
- One object a run (`v: 1`, drawn, clicks, tries, steps, rows, loads, wide, stopped), posted with `ai_check_save` and kept in the proposal's `steps.browser` (`pg_design_ai_browser_save()`, cleaned by `pg_design_ai_browser_clean()`); no column. Only an open proposal takes one; a later run replaces it.
- The tool result an assistant reads is `pg_design_ai_browser_tool()`: every try in words ("ok:" / "FAILED:"), the problems, the rows as the page wrote them, the failed loads, what is wider. The API's proposal answers it as `browser` (`object?`, null until checked).

## What does the card show?
- `pg_design_ai_proposal_present()` gives `browser` (`pg_design_ai_browser_present()`): green "Checked in the browser · 14 clicks, no errors", amber "Checked in the browser · 2 things to look at" with up to six lines (a failed try, the Console's first error with its place, a file that did not load, what is wider than the phone, the time limit), or amber "Not tried in a browser" on an open page proposal nobody checked. Nothing on a shared component's proposal or a closed one never checked.
- `drawBrowser()` in `designer_ai.js`, under the server's line; while it runs, "Checking in the browser · 3 of 12" with a turning mark (`.sd-ai-check-run`).
- Not tried and its page on the canvas (board C4): "Check it now" is the filled button, Apply quiet beside it; once checked Apply is the filled one again.
- A request that ends while the Studio watches it (the poll sees waiting turn to answered) has its proposals for the canvas's page checked at once (`checkAll()`). A proposal found when the Studio opens waits for "Check it now".

## What is left for a later step?
- The assistant giving its own steps: the runner takes them, but no tool or API field passes them yet.
- Pinegrap AI reading the result inside the same request: its loop runs on the server, one request at a time site-wide (`ws_ai_run()`), so a request waiting for a browser would hold every other one; how it should wait is the architect's to decide.
- Board C1's "Check this page" with its two lists, board B4's set head "2 pages not tried in a browser", other pages of a set (only the canvas's page is checked).

## Where are the tests?
- `tests/designer_ai_browser_test.php`: the runner's pure functions in Node (steps, hook placement, summary) and the server's clean, lines, card line, tool result, the panel's calls.

Related: docs/memory/designer/studio-assistant-browser-check.md, docs/memory/designer/studio-assistant-check.md, docs/memory/plans/studio-assistant-steps-2.md
