---
name: studio-assistant-check-unchanged-page
description: "Check this page's design" on a page the request has not changed: what the Studio Assistant's check reads, what it says without the browser, and why a question no longer closes as "did not finish"
module: designer_ai_check, designer_ai_browser
---

## What does check_design read when the request changed nothing?
- The request's own page as it stood in the Studio when the person asked, changes not saved yet included (`design_base`, `pg_design_ai_base_tree()`). With none sent, the saved page. The answer to the assistant says which.
- Every fault is told, not only new ones: the server's part (`pg_design_ai_check()` against an empty page) and, with the Studio open on the page, the browser's part (`studio-assistant-check-in-request.md`).
- The checks of classes and CSS (`ws_design_look_css()`) are left out: they read what an assistant wrote.
- It changes nothing: no draft, no revision, no card. The assistant is told to say what was found and to mend only when the person asked for that.

## What when the Studio is closed or does not answer?
- The server's part is told, and that the browser's part was not possible, in words the assistant is to repeat. No check follows such an answer, so it never says "after your answer".

## How does it count?
- It takes no round and stands in the work's list only: the two rounds stay for a change made after it. The browser looks once at the page as it is.
- Code: `includes/workspace/design_look_unchanged.php`, loaded by such a check alone.

## Why did a question close as "The request did not finish"?
- An answer without a change was sent back once with "If the request cannot be done, call fail": an assistant that had only answered a question called `fail`, and its words were shown under a failed request.
- Now an answer after a check goes out. Any other answer without a change is still asked about once, and is told that a question, a look or a check is answered by calling answer again.
- "I changed nothing" is no claim of a finished change (`ws_ai_done_claimed()`), so such an answer goes out at once.
- `fail` in a Studio request that changed nothing goes back once: words that answer or ask the person something go with `answer`. A second `fail` closes the request as failed. Claude's own `fail` call over the API is not asked about.

## Tests?
- `tests/design_look_unchanged_test.php`.

Related: docs/memory/designer/studio-assistant-looks-back.md, docs/memory/designer/studio-assistant-check-in-request.md, docs/memory/designer/designer-assistant-work-list.md
