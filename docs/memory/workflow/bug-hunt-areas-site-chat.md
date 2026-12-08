---
name: bug-hunt-areas-site-chat
description: Bug hunt of the site chat (area site-chat, #14307): the bubble's and the panel's composers, a visitor's text, "Make a support request"; the three faults fixed and what read clean
---

## Which area?
- `site-chat` of `bug-hunt-areas-13.md`: `chat.php` (the site half and the shared send checks), `chat_site.src.js` with its hand-kept `chat_site.min.js`, `assets/js/chat_backend.src.js` (a bundle: source only), `includes/fn/chat_requests.php`. Tests: `tests/chat_composer_send_test.php`, `tests/chat_requests_test.php` and the other `tests/chat_*_test.php`.
- The visitor chat hunt of 2026-12-01 (`bug-hunt-areas-visitor-chat.md`) read the poll, the late lines and the notes; this one read the composers and the request.

## What did it fix? (#14307)
- Enter that confirms a Japanese, Chinese or Korean IME word sent the half-typed text in both composers. The keydown now returns while `event.isComposing` or `keyCode` 229 (`chat_site.src.js`, its `.min.js`, `chat_backend.src.js`).
- A second Enter before the send's answer sent the same text again: the text area is emptied by the answer, and typing re-enabled the button. A `sending` flag (the bubble's `state.sending`, the panel talk's local `sending`) holds further sends until the answer or a failure.
- The bubble's text area had no limit while `pg_chat_check_body()` refuses over 2,000 characters whole; the visitor learned it only after sending. The site config carries `max_length` (`pg_chat_max_length()`) and the text area takes it as `maxLength`, as the panel's composer does.

## What read clean?
- `chat_requests.php`: who may (site chat, staff side, Manager or above, a valid address), the customer's lines after a sign-in adoption, the subject without `[#T<n>]` tags and its cut, the From name quoted or encoded with line breaks removed, the body sent base64, the duplicate Message-ID, the tie only to a matching address, the refusal's log line; the strip's button enabled on every path.
- A visitor's text: drawn with `textContent` in both scripts, `pre-wrap`; the page URL only in a `title`; the offline mail is plain text; the bell title escaped where shown; identity name cut at 100, address checked with `filter_var`.

## What was left?
- A request from a chat longer than 500 messages carries the first 500 (`LIMIT 500` in `pg_chat_request_make()`), so the newest lines are missing; which 500 is a behaviour question, not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/support-chat-request.md, docs/memory/workflow/bug-hunt-areas-visitor-chat.md
