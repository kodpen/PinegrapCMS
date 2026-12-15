---
name: decisions-made-product-236
description: Decisions made, product part 236 (2026-12-15): a provider sign-in that ties a member account not yet proven also removes its passkeys, second step and other provider links
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-235.md`.

## What else does a provider sign-in remove when it ties an account not yet proven? (owner, 2026-12-15, agent channel poll message 2423)
- Everything the account can be opened with. He chose "Hepsi kalksın"; not chosen: only for accounts opened after the upgrade, stay as before.
- It continues `decisions-made-schema-68.md`: for a member (role 3) whose value is 0 or 1 the tie removes the password, a waiting set password link, tokens and sessions. It now also removes the account's passkeys, its second step (the set-up, the backup codes, the remembered devices) and its links to other providers.
- The link to the provider that proved the address stays; the person is signed in through it and told once on the screen what was removed. They add a passkey, a second step or another provider again themselves.
- An account counted at the upgrade (value 1) is treated the same at its first provider sign-in. An account that already holds a real time is only tied, as before.
- Staff (Administrator, Designer, Manager): nothing is removed, as before.

## Why?
- The account was opened by somebody who never proved the address. Whatever that person added to it would keep opening it after the address's owner had signed in.

## Where is it built?
- `pg_signin_address_tie_apply()` (`includes/fn/signin.php`), described in `core/social-sign-in-address-match.md`.
