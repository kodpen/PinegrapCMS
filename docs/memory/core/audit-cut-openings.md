---
name: audit-cut-openings
description: How audit_log masks the secrets in a compacted value's opening (a cut JSON text): pg_audit_mask_starts(), JSON text past 64 KB, the 11.0.38 remask of lines written before #905
module: audit
---

## Which openings are masked?
- A text past `pg_audit_limits()` 'json' (64 KB) is never decoded, so `pg_audit_redact()` cannot mask the secrets in it by name. When it starts with `{` or `[`, the 200-byte opening it keeps goes through `pg_audit_mask_starts()`.
- Before the audit log bug hunt (2026-12-04), that opening was kept as it was: a feed token near the start of a 64 KB+ JSON text was written to the trail in clear.
- Other long text (no JSON) keeps its opening as it is.

## How is a cut opening masked?
- `pg_audit_mask_start()` reads each `"name": value` pair; when the name is a secret's (`pg_audit_secret_key()`), the value becomes `"***"`, or `"***` when the cut falls inside it.
- A text, a number, `true`/`false`, an object or a list are masked alike; `null`, `""`, `{}` and `[]` stay, as `pg_audit_redact()` keeps an empty value.
- The objects and lists of other names are read from inside, so a token in `"feeds":[{"token":…}]` is found.
- Before the bug hunt only text values were masked: `"pin": 123456` or `"credentials": {…}` stayed in clear.
- Names longer than 64 characters are not read.

## What about lines written before #905?
- An SEO settings save stored `config.product_feeds` as its text, whole or cut to its start, with the feed tokens in clear.
- Step 11.0.38 (PR #1792) masks those lines in place with `pg_audit_remask()`: `pg_audit_redact()`, then `pg_audit_mask_starts()`.
- Kept, not deleted (owner, 2026-10-26: who changed the settings stays); only changed lines are written. Masking a masked line again changes nothing.

## Tests?
- `tests/audit_log_test.php`: `test_audit_remask_feed_tokens`, `test_audit_large_json_text_opening_is_masked`, `test_audit_mask_starts_numbers_and_containers`.

Related: docs/memory/core/audit-trail-stored-values.md
