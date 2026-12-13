---
name: decisions-made-product-226
description: Decisions made, product part 226 (2026-12-13): an offer whose contact group condition names a deleted group applies to nobody; Edit Contact Group's Delete confirmation names the offers it stops
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-225.md`.

## What does deleting a contact group do to an offer that names it? (owner, 2026-12-13, agent channel poll 121, message 2118)
- How it came up: the bug hunt of the contact group form left it open (`core/contact-group-form-hunt.md`). An offer's condition "The customer is in the contact group" kept the id of a deleted group, and clearing the condition would open the offer to every customer.
- What the code did when he was asked: a group's delete sets the condition's group to 0 (`pg_contact_group_release_references()`, `core/contact-groups-opt-in-hunt.md`). The offer then applies to nobody, keeps its status, counts as incomplete on All Offers (`_pg_offer_is_incomplete()`), and Edit Offer answers "Please select a contact group." before it saves again. The person who deletes the group is told nothing about the offer.
- Asked: keep that and let the group's Delete confirmation name the offers; keep that and add nothing; disable the offer; refuse to delete a group an offer names.
- His answer: the first choice, "Uygulanmasın, silme onayı söylesin".
- Decided: the offer side stays as it is. The condition is never removed, the offer is neither disabled nor deleted, and a group an offer names can still be deleted. Edit Contact Group's Delete confirmation names the offers that stop applying when an `offer_conditions` row of type `contact group` names the group; with no such offer it reads as before.
- Architect's reading (2026-12-13): `DELETE /contact-groups/{id}` has no confirmation and is unchanged. A long list names the first few offers and the count of the rest. The step that builds the confirmation writes its own memory.

## What does this mean for a bug hunt or an audit?
- An offer that applies to nobody after its contact group was deleted is the decided behaviour, not a finding. Removing the condition is never the fix: it gives the discount to every customer.

Related: docs/memory/commerce/offer-group-condition.md, docs/memory/core/contact-groups-opt-in-hunt.md, docs/memory/core/contact-group-form-hunt.md
