---
name: erp-settings-intros-ease-round
description: Ease round ES9 of ERP Settings and Site Settings › Accounting (#15033): the ERP cards' intros and the providers' lines behind "How does this work?", Use Paraşüt, the screen's Save buttons in look A
module: accounting_settings_fold
---

## What stopped the job (as a role-3 accountant, set a late payment fee and see what the e-Fatura threshold does)?
- Used on a sandbox at 1440 and 390 px, light and dark (ERP on, store country TR). On ERP Settings four cards opened with long paragraphs: Late payment fee 236 characters, e-Fatura threshold 347, Stock planning 150, the rules' exemption code help 194; on a phone the threshold's intro alone took five lines above its boxes.
- On the pane's E-Invoice row the providers' radio lines ran 146 (Paraşüt) and 171 (İşbaşı) characters; the switch read "Enable Parasut Configuration" with no line, its field "Select field to used as Republic of Turkey identification number".
- Faults met on ERP Settings: the card Saves were the old `btn btn-sm btn-solid theme-primary`, the template buttons old outline buttons, the template states Bootstrap `badge`s.

## How is it laid out now?
- Each ERP card (`includes/erp/settings_cards.php`) opens with a ghost button "How does this work?" (`pg_accounting_guide_button()`, drawer `pg-acc-guide-<row>`) and one line; the whole old text stands in the drawer. Rows: `erp-rules` (the two VAT helps, only while editable), `late-fee`, `efatura-threshold`, `stock-plan`.
- The lines and whole texts: `pg_accounting_cards_help($card)` (pure but for `lang()`, `includes/fn/accounting_settings_fold.php`); `erp_settings_card_intro($card)` draws button and line; `erp_settings_cards_guide()` gives the drawn cards' entries.
- The pane adds them to its drawers (`$accounting_guide += erp_settings_cards_guide()`); ERP Settings prints them with `pg_accounting_guide_drawer()` (the settings screen's `<dialog class="drawer drawer-end">`; `includes/settings/drawer.php` is gated to settings). An intro's entry has no title: the drawer is already headed by the card's name.
- A provider's info has a `line` (registry default `''`); the radio shows it and its whole `description` joins E-Invoice's drawer after the provider choice's text (`$erp_edoc_guide`, `prep.php`).
- "Use Paraşüt" with the line "Adds Create Invoice and E-Shipment to the order screen; Paraşüt has to be connected."; "Field that holds the VKN/TCKN" (architect 2026-12-12). Keys of their own; Connections' "where it is used" row and the three Paraşüt refusals name the switch so and say "the accounting settings" (they said Ecommerce, wrong since the card moved).
- ERP Settings' Saves `pg-button pg-button-fill`, template buttons `pg-button-ghost` (toolbar) or `pg-button-quiet` (card), states `pg-pill`.

## What stays?
- Every posted name: `tests/erp_settings_intros_test.php` pins the cards' and the screen's names; `settings_accounting_ease_test.php` the pane's 41.

## What is left?
- The template card's document pills are still `nav nav-pills`, and the status list a `list-group`.
- Not verified (#15201): a site outside Turkey (the threshold card hidden, no drawer; read in code only); a role below 3 on ERP Settings (template editor only, no cards or drawers).

Related: docs/memory/ui/settings-accounting-ease-round.md, docs/memory/erp/erp-settings-cards.md, docs/memory/ui/panel-ease-round-rules.md
