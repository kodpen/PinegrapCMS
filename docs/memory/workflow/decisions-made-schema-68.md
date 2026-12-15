---
name: decisions-made-schema-68
description: Decisions list, schema part 68 (2026-12-15): the user column that keeps when an account's e-mail address was proven; what counts as proof; what a provider sign-in does to an account not yet proven
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-67.md`.

## Where is it kept that an account's e-mail address was proven? (owner, 2026-12-15, agent channel poll message 2344)
- In one integer column on `user`, added by a 2026.11.0 migration step with the idempotent helpers. He chose "Sütun; mevcut hesaplar sayılır, ilk sağlayıcı girişinde parola kalkar"; not chosen: existing accounts fully proven, existing members not proven, no column.
- Asked because two decided behaviours read it: a guest order joins only an account whose address is verified (`decisions-made-product-232.md`), and what a provider sign-in does when it ties an account.
- Three values: 0 not proven, 1 counted at the upgrade, a real time proven.
- Every account that exists when the step runs reads 1; an account opened later starts at 0. The step run again leaves a later account at 0.
- Column name and type are the PR's own call. A further column or table for this is asked again.

## What does a provider sign-in do when it ties an existing account? (owner, same poll)
- Value 0 or 1 and a member (role 3): the password is removed, a waiting set password link is cleared, tokens and sessions are closed, then the person is signed in and told once on the screen. A new password is set through the forgotten password mail.
- Staff (Administrator, Designer, Manager): nothing is removed. Architect: an administrator opens a staff account, a visitor cannot.
- Owner (2026-12-15, later the same day, through the architect: "Hepsi kalksın"): for that member every other way in goes too: passkeys, the second step (setup, recovery codes, remembered devices) and links to other providers. Only the provider of the sign-in stays; the notice names what went and that it can be added again.
- Either way the value becomes the time of the tie. An account that already holds a real time is only tied, as before.

## What counts as proof? (architect, 2026-12-15, agent channel message 2346)
- A provider's verified address equal to the account's: the tie at sign-in, a Connect with that address, an account opened by a provider sign-in.
- The use of a password link sent only to that address by e-mail (the forgotten password mail). A link shown on a screen (the order receipt) or handed over by an administrator is not proof.
- A change of the address sets the value back to 0, in every writer of `user_email`. Why: a proven account that takes another address has not proven the new one.

## What reads the value?
- A guest order joins an account whose value is above 0, so the orders of a running site keep joining as before.
- The provider tie above reads whether the value is a real time.

## What is not decided?
- Whether guest orders made with an address join the account when that address is proven later. Today they stay guest orders.
