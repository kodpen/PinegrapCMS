---
name: panel-ease-second-round
description: What the panel ease rounds ER1-ER11 (2026-12) left for a second round: product picker kind, drag order, guided tour, per-screen leftovers, field and shared-key questions
---

## What is this list?
- Leftovers of the eleven ease rounds, from their PR bodies; the architect decides what becomes a second round. Rules: `ui/panel-ease-round-rules.md`; detail: `ui/<screen>-ease-round.md`.

## What is shared by several screens?
- A product kind in the picker (`ui/picker-overview.md`): Product group and Featured & New Items each search with their own action.
- Drag to reorder a chosen list instead of typing a number: Product group's Sorting, Featured & New Items' places.
- The first-visit guided tour covers the screen and catches Enter while open (Product, Product group).
- Panel-wide: switch labels (16 px) and help lines (14 px) are Bootstrap's sizes, larger than look A's text (User).
- Phone rows: Contact's city/state/zip/country a row each; User's rights row title under its switch; Campaign's groups table one word a line; Marketplaces' Matched products header actions on three lines.

## What is left on each screen?
- Product (#15022): the side barcode panel has no title ("Edit Template" and the type list); Full Description and Details take 800 px, Details could fold.
- Page (#15031): `select_page_type()` groups ("Miscellaneous" mixes sign-in and site pages; shared with the Pages list quick edit); a starting-point sheet instead of the select; Layout Type could fold under Advanced; the SEO help runs several lines; Express Order and Shopping Cart settings have no groups.
- Contact (#15037): the subscription opt-in still opens as a popover; cards keep `.card`/`form-control`, not `pg-card`/`pg-input`; labels repeat "Business"/"Home" in their group.
- Shipping method (#15042): the variable base rate bands still open in a popover with "or" rows; a plain "free over" row would fit.
- Product group (#15030): the information, catalog display, image and SEO cards were not reworked.
- Campaign (#15038): Tab from the body kind goes back to Subject; New Campaign says nothing of a send time waiting for "Ready to Send"; Edit Campaign's Recipients keeps the old banner.
- Accounting settings (#15033): the ERP cards' long intros (`includes/erp/settings_cards.php`) and the Paraşüt/İşbaşı lines (`prep.php`) need the drawer on ERP Settings too.
- Marketplaces (#15039): the Pricing tab and the work cards were not part of the round.
- Featured & New Items (#15035): thousands of products still draw every row and post every box (max_input_vars); with no product, All has no "nothing yet" line.
- File screens (#15041): Edit File and Edit Design File keep name and description in two cards (the shared `pg_design_file_form_description_card()`).
- Cards still named "Main Informations": Edit Key Code, e-mail campaign profile, calendar event, product attribute, short link and contact group forms.

## What waits for the architect's answer?
- Product: `form_quantity_type` (Product Form) and `submit_form_quantity_type` (Submit Form / Add Comment) look doubled, with other defaults; `send_to_page` is saved even with private access off.
- Contact: "Business Fax" and "Home Fax" look rarely used; kept and not folded.
- Shared keys that read poorly, not reworded: "Enable Parasut Configuration", "Select field to used as Republic of Turkey identification number" (Accounting); "Primary/Secondary Weight Rate" (Shipping method).
- Marketplaces: whether the Connect dialog should offer to switch orders on (a new account starts paused on purpose): a product question.

## What was already decided?
- An orders-only right: the owner said "Şimdilik kalsın" on 2026-12-11, no new right; the rights summary line says what Commerce opens (`workflow/decisions-made-product-211.md`).
- The Product screen's new layout: owner yes for that step; a later change in `product_builder.php` is shown to him again (same file).

Related: docs/memory/ui/panel-ease-round-rules.md, docs/memory/workflow/architect-asking.md
