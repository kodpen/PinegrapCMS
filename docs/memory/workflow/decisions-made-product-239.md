---
name: decisions-made-product-239
description: Decisions made, product part 239 (2026-12-15): a sign-up or order that never asked the e-mail question keeps an existing contact's answer; a new contact starts not subscribed
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-238.md`.

## What happens to e-mail consent where the question was not asked? (owner, 2026-12-15, agent channel poll message 2514)
- He chose "Var olan izin korunsun, yeni kişi izinsiz başlasın"; not chosen: a new contact starts subscribed (the column's default 1), stay as before.
- Where the opt-in box was not drawn (a registration widget without the box, a provider sign-up, a designed express order without the box), `contacts.opt_in` of an existing contact is not written: the answer it holds stays.
- A contact made there starts with `opt_in = 0`, written by the code, never left to the column's default; nobody is subscribed without having been asked.
- The consent log writes no row there, as before: nothing was answered.
- Owner (2026-12-23, poll 400): such a contact is marked as not asked and is no refusal of its address: `decisions-made-product-321.md`.

## Why?
- Before, a member sign-up on such a widget wrote 0 to every contact with the same address (`pg_member_register()`), so a newsletter subscriber who signed up there left the newsletter without a word and without a log row.
- Leaving a new contact to the column's default would subscribe a person who was never asked, and such a contact cannot be sent to İYS as consent.

## What does it not cover?
- Boxes that start ticked: decided, they stay ticked (`decisions-made-customers.md`, "How is marketing consent collected?").
- A signed-in buyer whose card is not updated: still open (`core/consent-log-writer-gaps.md`).
- A custom layout that leaves the box out while the post still counts as asked: telling it apart needs the rendered layout; unchanged.
