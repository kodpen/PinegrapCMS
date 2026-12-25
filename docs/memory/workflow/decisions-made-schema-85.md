---
name: decisions-made-schema-85
description: Decisions made, schema part 85 (2026-12-23): auth_tokens.kind with its index, for the storefront API's customer token beside the website's session rows
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-84.md`.

## Does the sessions table get a column that tells a customer token from a website session? (owner, 2026-12-23, agent channel poll 388, message 5956)
- Owner (2026-12-23): "Sütun eklensin". Not chosen: a table of its own for customer tokens.
- Why asked: the storefront API's customer token is a row of `auth_tokens`, beside the website's cookie sessions; the design left the column to be approved when the sign-in step starts (`plans/storefront-api-customer-token.md`).
- Decided: `auth_tokens.kind VARCHAR(16) CHARACTER SET ascii NOT NULL DEFAULT 'web'` and the index `idx_user_kind (user_id, kind)`, with `install_add_column()` and `install_add_index()` in the open version's step, `baseline.sql` too. Rows that exist become `web`: a running site sees no change.
- VARCHAR, not ENUM: a later kind needs no MODIFY on a table every request reads. `idx_user` stays for the revoke-all path.
- Why one table: a password change, "sign out everywhere" and an account's deletion already delete every row of the person (`pg_auth_token_revoke_user()`), so a customer token is revoked by the same single path. A second table would need every one of those written again.
- With the column, every reader that means a website session asks for `kind = 'web'`: the cookie sign-in, the member's session list, the WAF's staff sign-in read, the device-lock and pinned-session rules.
- Step SF1 of `plans/storefront-api-agentic-commerce.md`.
