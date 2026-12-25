---
name: decisions-made-product-136
description: Decisions made, product part 136 (2026-12-01): Create Contact opens with "Opt-In Status" off; a contact typed in by staff is not a campaign recipient until the switch is turned on
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-133.md`.

## Does a contact added by hand start opted in? (owner, 2026-12-01, agent channel poll 16, message 263)
- Before: Create Contact (`add_contact.php`) opened with "Opt-In Status" on, so a person typed in by staff became a recipient of commercial campaigns unless the switch was turned off.
- How it came up: the architect's second tour of dev.pinegrap.com on 2026-12-01, adding one record on each screen that creates one.
- The question, with what it leaves alone: whether the switch starts off on Create Contact; saved contacts, import, the checkout and the forms not changed.
- Owner: "Evet, kapalı gelsin".
- Decided: Create Contact opens with "Opt-In Status" off. Whoever adds the contact turns it on for a person who agreed to receive commercial messages.
- Since 2026-12-25 (architect) the switch is three choices, "Not asked yet" chosen first: `core/create-contact-opt-in.md`.
- Not changed by it (the API and imports since: `core/new-contact-keeps-opt-out.md`): contacts already saved, Edit Contact, the list's opt-in actions, the per-group switches, import, the API, the checkout's and the forms' tick boxes.
- Running sites: nothing stored changes; only the screen's starting position.
- Plan: `contact-opt-in-default`, step OD1.

Related: docs/memory/workflow/decisions-made-product-133.md, docs/memory/ui/email-campaign-recipients-by-purpose.md
