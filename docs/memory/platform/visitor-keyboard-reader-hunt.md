---
name: visitor-keyboard-reader-hunt
description: Bug hunt of the public pages by keyboard and screen reader (2026-12-22): cookie notice over the focus, focus lost with a removed control, names; what is clean, what was left
module: consent, course_blocks
---

## How was it walked?
- A sandbox with six templates and the starter design, Playwright sending only keys at 1,440 and 390 px. At each stop: is the control on screen, does something lie over it, is a ring drawn, has it a name; live regions were recorded.

## Why does the cookie notice move to the top edge?
- Unanswered, it lies over the lower left corner of every page, and Tab goes on in the page under it: the focus was behind it on form fields and links. `clear_focus()` in `assets/js/pg_consent.js` puts `pg-cc-top` on it while it covers the focus, and takes it off when the focus is under it at the top. Covered at both edges (a tall text box): it stays.
- Only after Tab or a key in the notice, never after a pointer press: the notice must not move under a pointer. It looks again 120 ms after the last scroll.

## Where does the focus go after an answer?
- To the corner button; on a page with its own cookie settings link (no corner button) to the first drawn link, without a scroll for a pointer.

## Which controls took the focus with them?
- Comments (`frontend.src.js` and its hand-made twin): "View N more replies", the last "Show more comments", Delete. `focus_comment()` focuses the first new comment, or the one beside the deleted one (`comment_beside()`).
- Course "Mark as done" and the page summary button were disabled under the press: a browser takes the focus from a disabled button. The one in use gets `aria-disabled` and the `disabled` class, and its click handler checks it; the summary box takes the focus when its button goes.

## What had no name or said nothing?
- The browse list of the Form List View (`aria-label`, two templates and the starter's 26 copies), the accordion menu's sub-menus (`aria-expanded`), and the summary's download, which read out every percent (now every ten).

## What is clean?
- Designed forms (names, a refused send focuses the first bad field and names its error), the date box, phone menu, search suggestions, designed calendar, knowledge base votes, likes, comment edit, saved items, password strength; booking up to the choice of a day.

## What was left?
- `bug` issues: the starter design draws no focus ring and its icon links have no name; the classic comment form's fields and the classic calendar's lists have no name; booking drops the focus when the pressed time was taken meanwhile.
- A signature is drawn with a pointer only: no keyboard way exists.
- Site chat: `ui/site-chat-keyboard.md`. Not walked: pictures enlarged from a photo gallery (no album on the sandbox), a completed booking; of the account pages only My Account and the address form.

Related: docs/memory/platform/cookie-consent-notice.md, docs/memory/designer/designer-save-publish-focus.md
