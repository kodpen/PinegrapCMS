---
name: data-on-site-endpoint
description: Plan data-on-site, steps DT7 to DT9 in detail: the endpoint data_rows.php, its token, how a row is listed, added, updated and deleted from a site page, the limits, the page's script
---

## What is the endpoint? (DT7)
- Root file `data_rows.php`, built as `booking_slots.php`: `init.php`, JSON, `Cache-Control: private, no-store`, `X-Robots-Tag: noindex`, POST only, `pg_request_cross_site()` refused before the body is read, a body of 64 KB at most. Functions in `includes/fn/data_site.php`.
- Operations by `do`: `start`, `list`, `mine` (DT7); `add`, `update`, `delete` (DT8).
- Errors are JSON with a code and, for a value, its column: 403 `closed`, 401 `sign_in`, 422, 409 `changed_meanwhile`, 429 with `Retry-After`.
- `list`: the open columns' rows for whoever may view, 100 a page, with conditions and a sort. `mine`: the rows the signed-in member added, each with `id` and `revision`.

## What is the token? (DT7)
- `start` answers a token for one table: `table.user.issued.signature`, the signature `hash_hmac('sha256', 'data:' . payload . ':' . binding, ENCRYPTION_KEY)`, checked with `hash_equals()`, good for two hours.
- The binding is the signed-in member's session token. For a visitor not signed in it is a random value in an HttpOnly, SameSite cookie that `start` sets: a necessary cookie, named in the cookie notice's memory.
- Every write needs it. A token of another table, user, session or site is refused.
- It proves the request came from a page of this site in this visitor's browser, never that a value is true: values are checked on the server.

## How is a row written? (DT8)
- `add`: `pg_data_site_may(…, 'add', …)`. Only `site_rules.write` columns are taken; `fixed` values are set by the server (`now`, `elapsed` since the token's issue); each value passes `ws_wtable_cell_check()` and the rule's `checks`; then `limits`, then the table's 5,000 rows. `created_by` is the member, 0 for a visitor not signed in.
- `update` and `delete`: the row by `id`, inside `pg_data_site_row_scope()`; an update carries the row's `revision`; a delete puts the row in the bin (`ws_wtable_row_bin_put()`).
- The team's check and write functions are used past their team access test, which is split from them: no second copy of a cell check.
- `captcha` in the rules asks the form's provider (`waf/form-captcha-providers.md`). A token used for an add that sets `elapsed` is taken once (a `waf_rate_record()` on its signature).
- `events` false, as it starts: no flow start, webhook, inbox line or channel card.

## Which limits guard it? (DT7, DT8)
- By address, `waf_rate_exceeded(waf_ip_subject(…))` gated on `waf_ip_is_counted()`: reads 120 in 300 s, writes 20 in 600 s, `start` 30 in 300 s, each logged with `waf_log_event()` (`waf/README.md`). No address is stored.
- By member: the rule's `adds_per_day` and `rows_per_member`.
- Tests red first: the cross-site check before the body, each refusal, a token of another table or session, the row scope, a closed column in a write.

## What is the page's script? (DT9)
- `assets/js/pg_data.js`, loaded only by a page that asks for it: `PGData.table(id)` with `list()`, `mine()`, `add()`, `update()`, `remove()`. It calls `start` once and again when the token ran out.
- A sandboxed tool reaches it through its own page's relay, which is a site's content and is not written in this repository (`workflow/decisions-made-product-220.md`).

Related: docs/memory/plans/data-on-site.md
