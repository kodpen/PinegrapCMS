---
name: decisions-made-product-377
description: Decisions made, product part 377 (2026-12-25, owner polls 525, 526, 528): a ticked news box never subscribed, a record's rows in the site search, a sent answer while its form is off
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-376.md`.

## What happens to people who ticked a form's news box and were never subscribed? (owner, 2026-12-25, agent channel poll 525, message 8271)
- Before (#20647): a designed form's lone "Send me news" box was stored with the answer and subscribed nobody.
- Asked with three choices: staff choose from a list; a release note alone; subscribed by itself at the upgrade. Owner: "Personel listeden seçsin".
- A list on Submitted Forms names those people; staff subscribe whom they choose or set them aside, and "Set aside" can be undone there. The upgrade subscribes nobody.
- Architect, no schema: the consent line's day is the day of the tick, its source `form:<number>`. One audit trail line a person (who, today, the submission, the ticked day, the channel, the consent id; "subscribed", "asked by mail" or "set aside"), without the address, not cleared by age, gone with an erasure.
- Only a form with its own confirmation switch sends its link. İYS gets the true day, and the screen names its three business days.

## Does the site search find text in a record's rows? (owner, 2026-12-25, agent channel poll 526, message 8298)
- Asked for #20706 with two choices. Owner: "Evet, sayfada görünen satırlar".
- A record's search entry takes the rows and fields its page shows, and no others: what a visitor cannot read on the page is not found by the search.

## May a sent answer be changed while its form is switched off? (owner, 2026-12-25, agent channel poll 528, message 8397)
- Before (#20730): a form switched off still let its senders change or delete what they had sent.
- Asked with three choices: a form setting that starts off; always refused while off; left as it is and said. Owner: "Kapalı formda hep reddedilsin". No setting, no column.
- While a form is off nobody but staff changes a sent answer: both edit rights of the Form Item View page are refused, a sender's deletion too; an erasure goes by its own door. One sentence and a refused POST; the Site API, the storefront API and MCP alike. The form's settings say it at the switch.
- Architect's reading, told to the owner: what staff opened by name for one record goes on while the form is off: the Form Editor (also when the editor is the sender, as long as only a staff press sets it), an application programme's correction link (`core/application-review-correction-link.md`), a product that updates a submitted form.

Related: docs/memory/designer/collection-rows.md, docs/memory/core/application-review-correction-link.md, docs/memory/workflow/decisions-made-product-378.md
