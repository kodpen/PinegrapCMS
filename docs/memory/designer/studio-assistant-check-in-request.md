---
name: studio-assistant-check-in-request
description: The browser check of a page an assistant changes runs before its answer when the Studio is open on that page: the wait, its ends, what the assistant is told, what counts as its fault
---

## What is it?
- With the Studio open on the page, the check of `studio-assistant-browser-check.md` runs inside the request, before the answer or when the assistant calls `check_design`. Before, it ran after the answer and Pinegrap AI never read it.
- Code: `includes/workspace/design_look_browser.php` (loaded where it is used), `askedCheck()` in `designer_ai.js`.
