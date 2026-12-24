---
name: decisions-made-product-330
description: Decisions made, product part 330 (2026-12-24), owner: a tick on a mailing list counts as consent to marketing e-mail, on E-mail Preferences and at the newsletter form
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-329.md`.

## Does a tick on a mailing list count as consent? (owner, 2026-12-24, #19688)
- Before: on E-mail Preferences a person ticked a list, left the campaign box empty and read that it was saved; a campaign asks for `contacts.opt_in` = 1 as well, so they were never mailed and nothing said so.
- Owner (2026-12-24): a tick on a list counts as consent. Ticking a list is the person's own answer for marketing mail.
- On E-mail Preferences the boxes are tied: a list ticked ticks the first box before the person's eyes; the first box cleared greys the lists and nothing is sent. The save writes both, the consent log takes it, the notice says it in one sentence.
- A signed-in member who fills the newsletter form follows the same rule; a double opt-in form does it at the confirmation.
- No schema.

## Whose tick is it?
- The person's own hand only. A member of staff who adds a contact to a list, an import, the API and a Workspace flow are not that person's answer; they write what they wrote.
- A bounce or complaint block stays where the address is not proven.

Related: docs/memory/core/email-preferences-list-tick.md, docs/memory/core/form-single-opt-in-resubscribe.md, docs/memory/core/consent-log-writers.md, docs/memory/workflow/decisions-made-product-239.md
