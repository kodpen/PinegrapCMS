---
name: form-token-of-the-session
description: A classic form sent back with its typed values carries the present form token and the page, record and drawing it was drawn for, never those of the last send (liveform)
module: auth
---

## Which token does a form sent back with its values carry?
- The session's present one, always. `token` is one of `liveform`'s request-only fields: `add_fields_to_session()` keeps `''` for it, `output_field()` and `prepare()` leave it as `get_token_field()` drew it. `prepare()` skips it by name, so a token an older session still keeps does not come back.
- `field_in_session('token')` is still true after a send: the sign-in, sign-up and profile pages ask it whether the form was sent.
- The check is unchanged: a tab drawn before a sign-in and sent after it is refused, and the page opened again can be sent.

## What was the symptom?
- "Your session expired" at the second send of Shipping Address and Arrival, Shipping Method, Billing Information, Express Order and a Custom Form. The first send was refused, its answer page was never drawn (the page removes the form once drawn), and a sign-in renewed the token meanwhile.

## Which other hidden fields keep the value they are drawn with?
- `liveform::$drawn_fields`: page, next page, folder, recipient, address, product, comment item, "send to", signature, the checkout's "was the box shown" marks, `pg_form_issued` and `pg_form_drawing`. Only for a hidden field drawn with a value; one drawn empty is filled as before (a sign-in form's `send_to`, the values a page sets itself).
- Faults this ended: a custom layout answered "This form has expired" to every further send, because the old drawn time came back; a send on a second page of the same kind went to the first page; the next recipient's address step was sent for the recipient before.
- A new hidden field that names what was drawn joins that list. One a script fills with the visitor's choice does not: it has to come back.

## What about a form drawn as the session ends?
- A sign-in ended from elsewhere (device limit, revoked device) is noticed while a page is asked for. `initialize_user()` opens an empty session again before the page is drawn, as `logout.php` does; before, that page's form token was kept nowhere and its first send was refused.

Tests: `tests/liveform_drawn_fields_test.php`, `tests/session_token_binding_test.php`.
Related: docs/memory/core/refused-form-reason.md, docs/memory/core/session-token-binding.md, docs/memory/waf/form-submission-checks.md, docs/memory/designer/custom-form-sent-once.md
