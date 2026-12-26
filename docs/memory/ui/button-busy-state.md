---
name: button-busy-state
description: Buttons never change their label or lock for a fixed time during a request; the guard against a second press (3 s, the same button only); how an Ajax button disables itself.
---

## May a button say "Saving…" while it works?
- No. A button keeps its label during a request ("Kaydediliyor…", "Oluşturuluyor…" are not written) and is never locked for a fixed time: that kept screens that save over Ajax waiting long after the answer had come back. The old `data-loading-content` attribute was removed; do not bring it back.

## How are double submits stopped?
- `backend.src.js` (`window.pgSubmitGuard`, installed once per window) listens for `submit` and link `click` on `window`, so it runs after every handler on the element and on the document: a second submit of the same form by the same button, or a second click on the same link, within 3 seconds is cancelled.
- Nothing changes on screen, and the submitting button keeps its name and value in the request (a disabled button would drop them). Short on purpose: an answer that is a download leaves the page where it is and must be repeatable at once.
- Another button of the same form is a request of its own and is sent (#21221). The browser then waits for its answer alone, so a toast says to press the first button again if its answer has not come. Before, the second press was dropped without a word: Orders › Export, "Single file" then "Multiple files". A send whose button is not known counts as the same one.
- Left alone: an event a handler already cancelled (a form sent over Ajax, a link handled by script), a target other than `_self`, `download` links, `#` and `javascript:` links, clicks with a modifier key.
- A form that saves typed work is held longer, 30 s, by the form keeper (`form-keeper.md`).

## What does a button that sends its own request do?
- It is `disabled` exactly while its request runs, and enabled again on every path: success, an error answer and a network failure.

## Which screens send once for longer than 3 s?
- A request that writes something new on every run and may take longer than 3 s is sent once by the screen itself; the screens and how each does it are in `send-once-screens.md`.

Related: docs/memory/ui/admin-screen-toolbar-rules.md, docs/memory/ui/send-once-screens.md
