---
name: panel-ease-second-round
description: Plan (architect 2026-12-12): the second ease round of the panel screens, from what the rounds ER1-ER11 left; steps ES1-ES13, the architect's answers to the rounds' questions, what is left out
priority: 5
---

## What is asked?
- Owner (2026-12-11, `workflow/decisions-made-product-209.md`): what is there is made easier before new features are added. Eleven screens had a round in 2026-12; this plan is what their PR bodies left, chosen by the architect.
- Rules of a round: `ui/panel-ease-round-rules.md`. What each step does: `panel-ease-second-round-steps.md`. Detail of a screen: `ui/<screen>-ease-round.md`.

## What does it never do?
- What a round never does: remove a field, rename a posted name or value, change a default, a right, a save check or the API.
- Add a table or a column, or build a new feature: those are listed under "What is left out?".

## Which steps? (claim as `[plan:panel-ease-second-round] <step>`)
One screen, one worker, one PR. The steps do not wait for each other, but for the ones named: two steps never hold the same file.

- ES1 (S) The six cards still named "Main Informations".
- ES2 (M) Contact.
- ES3 (S) User: the rights rows on a phone.
- ES4 (M) Campaign.
- ES5 (S) Marketplaces: the Matched products header on a phone.
- ES6 (M) Product: the barcode panel, the long text cards, the two quantity kinds. A kept screen.
- ES7 (S) Edit File and Edit Design File: name and description in one card.
- ES8 (M) Product group: the cards the first round did not reach.
- ES9 (M) Accounting and ERP settings: the long intros, the two keys that read poorly.
- ES10 (M) Page: page kinds' groups, Express Order and Shopping Cart settings.
- ES11 (M) A product kind in the picker; after ES8 and bug #15118.
- ES12 (M) Drag to reorder a chosen list; after ES11.
- ES13 (S) Close-out: lasting lines to `ui/`, this plan and its steps file deleted.

## What did the architect answer? (2026-12-12)
- Product: `form_quantity_type` (Product Form) and `submit_form_quantity_type` (Submit Form, Add Comment) are two things, read apart by the cart and Express Order. Both stay with their defaults; each sits in its own group and its label does not repeat the group.
- Product: `send_to_page` stays stored while private access is off, so the choice returns with it.
- Contact: "Business Fax" and "Home Fax" stay (a column, import, export and the API use them) and fold; a fold holding a value opens by itself.
- "Enable Parasut Configuration" becomes "Use Paraşüt", and the sentences that name the switch name it so; "Select field to used as Republic of Turkey identification number" becomes "Field that holds the VKN/TCKN". Each is a key of the screen's own.
- "Primary/Secondary Weight Rate" stay: their Turkish is settled (`commerce/shipping-panel-terms.md`) and the fee help says what they mean.
- Marketplaces: the Connect dialog's last step is decided and built (`workflow/decisions-made-product-213.md`).

## What is left out?
- Panel-wide: switch labels (16 px) and help lines (14 px) larger than look A's text. The look's matter, not a round's.
- New features: a starting-point sheet for a new page; a plain "free over" row for a shipping method's rate bands.
- The Marketplaces Pricing tab and work cards: a round of their own.
- Bugs given on their own: Featured & New Items draws and posts every row (#15118); the guided tour catches Enter (#15119).

## What was already decided?
- An orders-only right: the owner said "Şimdilik kalsın" on 2026-12-11 (`workflow/decisions-made-product-211.md`).
- The Product screen is a kept screen: a change in `product_builder.php` is shown to him first (`ui/look-kept-screens.md`).

Related: docs/memory/ui/panel-ease-round-rules.md, docs/memory/plans/panel-ease-second-round-steps.md, docs/memory/workflow/architect-asking.md
