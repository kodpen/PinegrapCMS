---
name: form-token-redrawn
description: A classic form drawn again after a sign-in carries the session's own form token, not the one kept with its fields (liveform::prepare()); why the kept one stays in the session
---

## What was the symptom?
- A classic form (checkout address, method, billing, Express Order, Custom Form) sent with a field missing, a sign-in, then the form sent again: "it appears that your session expired" (#20067, PR #20035).

## Why?
- `liveform::add_fields_to_session()` keeps every posted field, `token` among them, and `prepare()` wrote each kept value over the tag it was drawn with. The sign-in had given the session a new token.

## What is the rule?
- `prepare()` leaves an input named `token` as `get_token_field()` drew it; every other field keeps what was typed.
- The kept `token` is not removed: the sign-in, membership and E-mail Preferences screens read `field_in_session('token')` as "this form was sent".
- Designed widgets write their token themselves and were not affected.

Tests: `tests/form_token_redrawn_test.php`.

Related: docs/memory/core/guest-session-flag.md
