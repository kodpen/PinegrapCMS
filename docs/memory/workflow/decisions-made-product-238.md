---
name: decisions-made-product-238
description: Decisions made, product part 238 (2026-12-15): a forgotten password link that first proves a never proven member account also removes its passkeys, second step and provider links
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-237.md`.

## What does the forgotten password link remove when it first proves an address? (owner, 2026-12-15, agent channel poll message 2478)
- He chose "Yalnız hiç kanıtlanmamış hesaplarda kalksın"; not chosen: on every account, stay as before.
- It continues `decisions-made-product-236.md`. Setting a password from the Forgot password mail proves the address (`core/account-email-proven.md`). For a member (role 3) whose value is 0, an account opened after the upgrade and never proven, that first proof also removes the account's passkeys, its second step (the set-up, the backup codes, the remembered devices), its links to every provider, and its tokens and other sessions, as the provider tie does.
- The person is told once on the screen what was removed, and adds a passkey, a second step or a provider again themselves.
- An account counted at the upgrade (value 1) keeps all of them: the reset changes the password and stamps the address, nothing else. Here it differs from the provider tie on purpose.
- An account that already holds a real time, and staff (Administrator, Designer, Manager): nothing is removed, as before.

## Why?
- A never proven account was opened by somebody who did not show the address is theirs. A passkey or a provider link that person added kept opening the account after the address's owner had set a new password, and the account then counted as proven, so a later provider sign-in removed nothing either.
- An older account was counted at the upgrade without proof either way, and its second step is most often its real owner's. Removing it on a reset would let anybody who reads the mailbox pass the second step with a forgotten password mail.

## Where is it built?
- Beside the stamp in `set_password.php` (`pg_set_password_link_proves_email()`, `includes/fn/auth.php`), with the removals of `pg_signin_address_tie_apply()` (`includes/fn/signin.php`) shared, not copied.
