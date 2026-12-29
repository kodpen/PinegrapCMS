---
name: lang-pack-french
description: The French panel pack: offered since 2026.11.0 as "Français", its key count, the top-up of later keys, which word was chosen where two competed, what the screens showed
module: software_languages
---

## Since when is French offered?
- 2026.11.0 (#17634): `fr` is a line of `pg_software_language_catalog()` with its own name "Français", left to right, week from Monday ([[software-languages]]).
- Its wording is `includes/local/fr/<shard>.json`, written in eight steps (#17477 to #17517), terms and marks from [[lang-pack-french-terms]].

## How complete is it, and how are later keys added?
- The top-up of 2026-12-29 brought it to 100,849 of 100,849 keys. Template sample texts are included. A key a later PR adds shows in English until the next top-up.
- `php tools/lang_pack.php fr --missing > <file>`, translate, `php tools/tr_add.php --lang=fr --from=<file.json>` ([[lang-pack-translating]]). A sentence that names a button quotes the French label the panel shows.
- `tests/lang_pack_french_test.php` stops a top-up that brings back a second word for a settled term, “ ”, a straight apostrophe, a plain space before a mark, a capital month or day, or a translated slash command.

## Which word was chosen where the steps had two?
- Workspace: a flow's box=bloc (cadre is a box on a canvas, case a box to tick); arm=branche; an outcome a flow chooses=issue (the key "Outcome" alone=Résultat); quiet hours=heures de silence; watcher=observateur; digest=résumé; sketch=esquisse; dry run=essai à blanc.
- Panel: two-step verification=validation en deux étapes; rate limit=limite de requêtes; token=token (jeton only for a time stamp or a form); experiment=test; release bundle=lot; drawer=tiroir, sheet=volet; hero=hero; featured=mis en avant; Catalog Manager=Gestionnaire du catalogue.
- Shop: cart quote=devis de panier; key code=code clé; packing slip=bordereau d’emballage; shipping zone=zone de livraison; tax zone=zone fiscale; e-Invoice=facture électronique; e-Archive stays e-Archive.
- Templates: taproom=salle de dégustation; health plan=formule santé; home care plan=formule d’entretien; a library's branch=annexe; members' area=espace membres; a campsite's cabin=chalet.
- Money: remainder of an invoice=reste (clore le reste); the books start=début des comptes; unallocated=non affecté; closed to sale=fermé à la vente; Data table=tableau de données.
- Passkey and Access key are both "clé d’accès", the usual word for each; no screen shows the two together.

## Which wording must another list know?
- `erp_import_field_synonyms()` lists the French heads the accounts import reads back: "Document language" is "Langue des documents".

## Why are "ago" and "from now" worded first?
- `get_relative_time()` builds `{var:1} minute{suffix:1} {var:2}`; French puts "il y a" or "dans" (the second value) before the count.

## What did the screens show at 1440 and 390 px?
- Opened: the dashboard, all twenty Site Settings panes, View Order, View Orders, All My Pages, the designer, a Workspace channel, products, offers, users, contacts, the installer. Every button, tab and table head was measured against the English panel.
- Shortened because they broke a line or left their box: "Team and working hours", "Closes again", "Email Gift Card", "Add a box" (Ajouter), "Waits for an answer" (En attente), "Save and Keep Editing", the Google Analytics "Tag off · figures not connected" badge.
- Second look, 75 screens (#17867): words with a second meaning ("No box"=Aucune boîte mail), a label in {var:N} after a colon ("Aperçu : Agence"), and long phone toolbars.
- Left: a list's "Select all" ends in "…" at 390 px; "Visitors and privacy" takes two lines in the Site Settings menu; the designer's three palette tabs are cut with an ellipsis.

## What is still wrong?
- "Start" is one key for a beginning ("Début") and for the button that starts the designer's tour; the button wants a key of its own.
- Edit Product's tax rate help writes the rate with a point ("8.25 %"): `format_tax_rate()` is put into the sentence as it is stored.
