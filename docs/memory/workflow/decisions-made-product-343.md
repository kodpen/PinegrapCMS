---
name: decisions-made-product-343
description: Decisions made, product part 343 (2026-12-25, architect), rules only: who an offer counts as a guest's orders, old ways into a handed-on account, files, a reference field, a shared address or number
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-342.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## Whose orders does an offer count for a guest? (architect, 2026-12-25)
- Every placed order whose billing e-mail is the cart's, whatever account the order carries. The member's side is unchanged (`decisions-made-product-304.md`).
- The line of 2026-12-23 that left a member who signs out open is taken back.

## What does Edit User say when somebody else's account gets another e-mail address? (architect, 2026-12-25)
- The save's notice names the provider links, passkeys and second step the account still has, by kind and number, and offers "Remove the old ways in" to who has the rights of the two buttons. Nothing is removed by itself; the API answers with the same warning.

## Who may copy, pack or find a file? (architect, 2026-12-25)
- Only who may open it. One function answers "may this user open this file" for every door that hands a file's bytes or words on. A copy is refused, never made and hidden. The texts of attachments are not indexed by the site search.

## Which records does a form's reference field offer a visitor? (architect, 2026-12-25)
- A form that has any record view, wherever it stands (public, behind a sign-in, in Drafts, in the bin), offers a visitor only the records a view they may open lets through; only a form with no record view at all keeps all its choices; the panel offers everything.
- A required field stays required when nothing is left to choose; a hint to sign in stands beside it only where a sign-in could give a choice. System Status names each form whose required reference field offers nothing to a visitor who is not signed in.
- A field's stored upload folder stays when somebody without the folder's right saves the form; a newly chosen one is checked.

## When is an address or number marked as once shared? (architect, 2026-12-25)
- Whenever a contact stops carrying an e-mail address or a mobile number that another contact or account still carries, and records exist that carry only it: an erasure that left records out, the passive contacts rule, a deleted card, a merge, a changed address or number. One function, every door.

## What holds for an application's doors? (architect, 2026-12-25)
- A channel's @ list offers an application by the function the sending asks, never by stored permissions alone.
- "Remove Card Data for Selected" asks the right to see card data for every order.
- Every API route that can close an order's invoice asks one gate for an app connected by sign-in while the order's gift cards wait; where the cards are made, such a call makes none and they stay waiting.
