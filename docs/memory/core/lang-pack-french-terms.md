---
name: lang-pack-french-terms
description: How every French pack piece is written: "vous", the infinitive on buttons, sentence case, plural "(s)", gender, the ’ apostrophe, « », the no-break space; the word lists are in two files beside it
---

## Where are the words?
- Actions, states, site, people, data: [[lang-pack-french-terms-panel]]. Shop, invoices, Workspace, short column heads, months: [[lang-pack-french-terms-shop]]. Read all three before a piece.
- Counted on 2026-12-21 from the 88,135 Turkish keys, as [[lang-pack-german-terms]]: a word by the keys it is in, plain and sample-site words left out. A word with one obvious French form (Date, Message, Total) is not listed.

## Which form does a verb take?
- A button, menu line or link that acts: the infinitive (Enregistrer, Ajouter une page), never "Enregistrez". It keeps its article; a column head drops it.
- A sentence telling the reader to act: the "vous" imperative (Choisissez un fichier.); "Please" is dropped, "Veuillez" only in an error. Never "tu".
- Something under way: a noun (Loading…=Chargement…; Saving…=Enregistrement…). Done: the participle (Enregistré.). "Cannot"=Impossible de; "Could not"=Impossible de; "No … yet"=Aucun … pour l’instant.

## Which case and gender?
- Sentence case everywhere, titles too: "Site Settings"=Paramètres du site. Names, days and months follow French: lundi, janvier. Capitals keep their accents (État, À).
- A state agrees with its noun; alone it is masculine singular. No "·e", "(e)" or "/e" for people: the masculine, or a neutral turn (Connexion établie, not "Vous êtes connecté(e)").

## How is a {var:N} built into a sentence?
- Its gender and first letter are unknown: no le, la, l’, du, d’ or agreeing word right before or after it. Put a noun first (La page {var:1} a été supprimée.) or a colon (New {var:1}=Nouveau : {var:1}).
- Beside a bare one, use words of one form: obligatoire, introuvable, disponible, "Suppression de « {var:1} »".
- A count drops `{suffix:N}` and takes "(s)" on noun and participle: {var:1} produit(s) supprimé(s); -al and -au: canal/canaux. Two keys for one and many: singular and plural, no brackets.

## Which typographic marks?
- Apostrophe: always ’ (U+2019), never '. Some screens print `lang()` raw inside a quoted script text (`edit_ad_region.php`, `view_menu_items.php`), where a ' breaks the button ([[output-escaping]]).
- No-break space: U+00A0, the one kind used, before `:` `;` `?` `!` `%`, inside « », and between a number and its unit (units stay: MB, GB, kg). A CSS value (100%, 12px) is left as it is. Never the thin U+202F, `&nbsp;` or a plain space.
- No space goes before a colon in a time, an address, code or a typed form (`contact:12`, h:mm), nor before … or a full stop. A `:` the code adds after `lang()` is left alone: no space is added at a wording's end for it.
- Quotation marks "…" and “…” become « … ». Straight " stays in code and tag attributes; `&quot;` stays, `--check` counts it.
- 1,200=1 200 (no-break space); 1.5=1,5; $1,200=1 200 $. A `date()` pattern key keeps the order of day and month and takes the 24-hour clock: j/n/Y g:i A=d/m/Y H:i, n/j/Y g:i A=m/d/Y H:i.

## What stays as it is?
- Pinegrap AI, Page Design Studio, Artifact Canvas, Studio, Widget, Webhook, Token, Cookie, Blog, Chat, Design, Newsletter, Marketplace, Podcast; other makers' names; code, file types, addresses, search words a person types in code.
- Every other screen or module name is translated by the lists.
- About a third longer than the English at most; a button that would run over takes the shorter word, never an abbreviation outside the list.
