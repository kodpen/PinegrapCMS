---
name: panel-ease-second-round-steps
description: What steps ES1-ES12 of the plan panel-ease-second-round do on each screen: the cards, phone rows, folds and shared picker parts the first ease rounds left
---

## Where is the list?
- In `panel-ease-second-round.md`, with the architect's answers. Every step keeps `ui/panel-ease-round-rules.md`: use first with a named job, the posted names pinned by a test, the screen opened on a sandbox at 1440 and 390 px, light and dark, the screen's note corrected.

## What do ES1 to ES5 do?
- ES1: the card named "Main Informations" on Edit Key Code, the e-mail campaign profile, the calendar event, the product attribute, the short link and the contact group forms is named by what it holds. Nothing else of those forms.
- ES2, Contact (#15037): city, state, zip and country no longer a row each on a phone; the cards take `pg-card` and the fields `pg-input`; a label does not repeat "Business" or "Home" inside its group; the two Fax fields fold; the subscription opt-in leaves its popover for a row of the form.
- ES3, User (#15032): a rights row's title stands beside its switch on a phone, not under it.
- ES4, Campaign (#15038): the groups table does not break a word a line on a phone; Tab from the body kind goes on to the body; New Campaign says when a send time is waiting for "Ready to Send"; Edit Campaign's Recipients loses the old banner for the look's alert.
- ES5, Marketplaces (#15039): the Matched products card's header actions fit one row, or a menu, on a phone (`look-marketplace-ranks.md`).

## What do ES6 to ES10 do?
- ES6, Product (#15022): the side barcode panel gets a title; Full Description and Details no longer take 800 px (Details folds); the two quantity kinds sit in their own groups. `product_builder.php` is kept: the worker makes the before and after pictures, the architect asks the owner, and the PR stays a draft until his yes. After #15131.
- ES7, file screens (#15041): Edit File and Edit Design File hold the name and the description in one card (the shared `pg_design_file_form_description_card()`).
- ES8, Product group (#15030): the information, catalog display, image and SEO cards by the rules.
- ES9, Accounting settings (#15033): the ERP cards' long intros (`includes/erp/settings_cards.php`) and the Paraşüt and İşbaşı lines (`prep.php`) go behind "How does this work?" on ERP Settings too; the two reworded keys of the plan's answers, with every sentence that names the switch.
- ES10, Page (#15031): `select_page_type()`'s "Miscellaneous" group is split (sign-in pages apart from site pages; shared with the Pages list's quick edit); Layout Type under Advanced; the SEO help one line with the rest behind "How does this work?"; Express Order's and Shopping Cart's settings in named groups.

## What do ES11 and ES12 do?
- ES11: the picker (`ui/picker-overview.md`) gets a product kind; Product group and Featured & New Items search through it instead of an action of their own. One PR builds the kind and moves both screens.
- ES12: a chosen list is put in order by dragging, with the keyboard's way beside it, instead of typing a number: Product group's Sorting and Featured & New Items' places. The posted order values stay what they are.

## What does a step do when it meets more?
- A fault or a part not in the look on its screen is fixed in the same PR (`workflow/screen-step-fixes-what-it-meets.md`); a field that looks dead or doubled is a line for the architect in the PR body, never removed.
- Past about 1,000 product lines the worst part is done and the rest is written as left in the screen's note.
