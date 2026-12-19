---
name: prototype-share-links-hunt
description: Bug hunt of prototype share links (2026-12-19): a token under a NUL-cut name redacted, a token with a line break no guess; what read clean and what was left
module: prototype_links
---

## What was fixed?
- `pg_proto_link_redact_uri()` cuts a parameter name at its first NUL byte, as PHP does: `?link%00x=<token>` fills `$_GET['link']` and kept the token in REQUEST_URI, QUERY_STRING and every log made from them.
- `pg_proto_link_token_shape()` uses `$/D`: a token with a final line break (`%0A`) passed, reached the database and counted a WAF offence as a guess.
- Tests: `tests/prototype_links_hunt_test.php`.

## What read clean?
- Token: 32 random bytes, looked up by SHA-256 with `hash_equals()`; revoked, expired, gone and unknown give one 404; only an unknown token of the right shape counts an offence.
- Design delete paths and bundle delete revoke the links; a bundle published or taken back answers 404 in the viewer and the frame.
- Password: the try is counted by one conditional UPDATE before the check, so a burst gets no extra checks; the right one clears the count. Cookie per link id, HMAC over id, password hash and expiry, HttpOnly, Lax, Secure on https, path prototype.php; the form escapes its values and checks the CSRF token.
- Frame: signed over design, page, link, expiry, item, record, bundle; `hash_equals()`; bound to the session; the link read again on every frame (revoked meanwhile: 404); pages limited to the link's own design or bundle; the folder gate for anyone links.
- Uses once a session, never on a page move, HEAD, a bot or the password form; pages opened by one conditional UPDATE under 200; the dialog counts only the design's pages now.
- `?l=<id>` opens only for a session marked with the token's hash; the API routes are for administrators and designers only.

## What was left open?
- A team link's frame does not read the viewer's role again (a person's frame does): a role taken away ends it only at the frame's 15-minute expiry or the next viewer load.
- A link keeps opening after its maker's account is disabled or deleted; whether it should is a product question, not asked.
