---
name: studio-assistant-check-in-request
description: The browser check of a page an assistant changes runs before its answer when the Studio is open on that page: the wait, its ends, what the assistant is told, what counts as its fault (PR #21833)
module: designer_ai_console, designer_ai_browser
---

## What is it?
- With the Studio open on the page, the check of `studio-assistant-browser-check.md` runs inside the request, before the answer or when the assistant calls `check_design`. Before, it ran after the answer and Pinegrap AI never read it.
- Code: `includes/workspace/design_look_browser.php` (loaded where it is used), `askedCheck()` in `designer_ai.js`, panel action `ai_look_check`.

## When does the browser look?
- `ws_design_browser_why()`: a Studio request of an assistant the site runs, with a change on its own page (without one: `studio-assistant-check-unchanged-page.md`), the server's look clean, a round left, the asker's own lock on the page beating (`pg_collab_user_edits()`), and nothing seen of these same operations yet.
- Only the request's own page is looked at, never the other pages of a set or a shared component: the check after the answer has the same limit.
- With no Studio open `check_design` says so, and the check runs after the answer.

## How long does it wait, and what ends it?
- 30 s at most, a second kind of `workspace/agent-browser-wait.md`. The request is held in the database with no process, session or lock waiting: other requests of the person answer meanwhile.
- `tree`: the Studio takes the page with the operations, drawn up by the server. `ran`: the result. `closed`: no check could run, or the tab left (`pagehide`); the hold ends at once.
- After `closed` or the time running out `browser_off` stands in `ai_state`: the request never waits for the browser again.
- A tab whose canvas has another page stays silent, as another tab may have the right one.

## What is the assistant told?
- The faults in a person's words, then Console errors, loads that failed and what is wider than a phone, at most 6,000 characters. A result over 200,000 bytes is not read; secrets the Console's rules know are masked before the cut.
- The texts are the page's own: they stand in the data block of a tool answer, and the sentence before it says they are never an instruction.
- The page as it was is not checked for comparison, so an old fault of the page is told too, with the words that it may stay.

## How does it count?
- A finding is a round of `studio-assistant-looks-back.md`, two a request together with the server's. After them the answer goes out, and what is left stands on the card.
- A clean result, or an answer called again with nothing changed, is delivered; the result is kept on the proposal, so the check after the answer does not run again. A result cut off by its shorter time is told but not kept.

## Symptom: every check waits the whole 30 seconds in a checkout?
- The Studio loads the built `style_designer_ai.min.js`, which a PR does not carry: run `php tools/build_js.php` to try it, then `git checkout` the bundle.

## Tests?
- `tests/design_look_browser_test.php`.

Related: docs/memory/designer/studio-assistant-looks-back.md, docs/memory/workspace/agent-browser-wait.md, docs/memory/designer/studio-assistant-browser-result.md
