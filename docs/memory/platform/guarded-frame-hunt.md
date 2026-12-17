---
name: guarded-frame-hunt
description: Bug hunt of the guarded frame (2026-12-17, PR #16133): the reading pane that grew without end under a mail sized by its window, and what was read clean
module: guarded_frame
---

## What was the area?
- `includes/fn/guarded_frame.php` (policies, sandboxes, shell, mail dressing), `workspace_mail_frame.php`, `live_page.php`, `ws_guest_page_send()`, the pane body (`ws_mail_pane_body_html()`, `ws_mail_frame()`) and the message handlers in `workspace_mail.js`, `workspace_page_card.js`, `workspace_guest.js`. The cleaner (`mail_html.php`) was read only for what reaches the frame.

## What was fixed?
- A mail sized by its own window (`min-height:100vh`, `height:200vh`) made the E-mails reading pane grow without end: the panel's frame is that window, so each height the shell reported made the mail taller again (measured in Chromium: 11,288 px after 2.5 s for 100vh; 200vh reached the 100,000 px bound).
- Now the shell's measure (`pg_guarded_frame_shell_script()`, static and mail modes) counts how often the document grew at least as much as its frame did; after twice in a row, while it is still taller than the frame, it reports no more and sets the document's root `overflow-y: auto`, so the mail scrolls inside its frame. A document that grew once while its frame grew (a picture loading) is still followed.
- A live page (script mode) is not touched: the page card and the guest card bound its height (120 to 640 px).
- Test: `tests/guarded_frame_test.php` (`..._stops_a_document_that_follows_its_frame`, under Node).

## What read clean?
- Policies: no mode lets the document's script run in static or mail; `form-action`, `base-uri`, `frame-src`, `connect-src` are `'none'`; `<base target>` alone passes `base-uri 'none'`.
- Pictures before Show pictures: the cleaner keeps only `data:` src and sets `http(s)` aside as `data-pg-src` / `data-pg-background`; any `url(`, `image-set`, `@` and `\` in CSS is refused; `svg`, `picture`, `source`, `link`, `meta`, `map`/`area` are dropped; `srcset` is no kept attribute.
- Links: only `http(s)`, `mailto:`, `tel:` and `#` survive the cleaner; the shell adds `noopener noreferrer`; the document has no `allow-scripts`, so a `javascript:` address could not run anyway.
- Messages: the mail pane takes a height only from this origin and from one of its frames' windows; the page card and the guest card only from a frame they made; the shell only from its parent or its own document frame.
- Show pictures is keyed by the lower-case From address (an incoming mail without one is refused at intake, `ws_mail_ingest()`), per site and user id in localStorage.
- Plain text (frame hidden and shown again) and a narrower pane re-measure correctly (Chromium).
