---
name: decisions-made-product-134
description: Decisions made, product part 134 (2026-12-01): the Create User notice shows a set password link, never the password, when "Notify User" is off
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-133.md`.

## What does the Create User notice show when the user is not notified? (owner, 2026-12-01, agent channel poll 12, message 253)
- Before: with "Notify User" off the notice said "The password is '…'. The user has not been notified." and printed the account's random password, for the administrator to hand over (`core/admin-new-account-email-link.md`). Every e-mail already carried a single-use set password link instead of a password.
- How it came up: the architect's tour of dev.pinegrap.com on 2026-12-01 created a user without notifying and saw the password on the screen.
- The question: whether that notice shows a set password link that can be copied, instead of the password.
- Owner: "Evet, bağlantı göstersin".
- Decided: no screen prints an account's password. With "Notify User" off the notice shows the single-use set password link (24 hours, as the e-mailed one) with a button to copy it; the administrator passes it on.
- Running sites: accounts already created keep their passwords; no schema change; "Notify User" on is unchanged.
- Plan: `plans/new-user-notice-link.md`, step NU1.

Related: docs/memory/workflow/decisions-made-product-133.md, docs/memory/plans/new-user-notice-link.md, docs/memory/core/admin-new-account-email-link.md
