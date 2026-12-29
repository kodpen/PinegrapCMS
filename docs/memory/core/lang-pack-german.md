---
name: lang-pack-german
description: The German panel pack: offered since 2026.11.0 as "Deutsch", its key count, the top-up of later keys, plurals without {suffix:N}, what the screens showed
module: software_languages
---

## Since when is German offered?
- 2026.11.0 (#12200): `de` is a line of `pg_software_language_catalog()` with its own name "Deutsch", left to right, week from Monday ([[software-languages]]). Site Settings > General > Software Language, the installer and the browser language (`de-DE`) offer it.
- Its wording is `includes/local/de/<shard>.json`, one file per shard as for Turkish; written by sessions in eight steps (DE1 to DE8, #12149 to #12179), terms from [[lang-pack-german-terms]] and [[german-terms-newer-parts]].

## How complete is it?
- 2026-12-28 (the last top-up before the cut of 2026.11.0): 99,455 of 99,455 Turkish keys, `lang_pack.php de --check` 0 problems; no text is left out on purpose.
- What the panel showed, word by word: [[panel-in-german-hunt]].
- A key a later PR adds is shown in English in a German panel until a top-up; nothing breaks.

## How are later keys topped up?
- `php tools/lang_pack.php de --missing > <file>` lists what Turkish has and German lacks; the session translates them and writes `php tools/tr_add.php --lang=de --from=<file.json>` ([[lang-pack-translating]]). The DE9 top-up was 139 keys, the DE10 one 8,183 (design templates, flows and assistant jobs, the Artifact Canvas, Amazon, Etsy, TikTok Shop, QuickBooks), the one of 2026-12-28 5,349 (Site keeper, flows, withdrawals, update notes).
- A sentence that names a button or setting quotes the German label the panel already shows (search the pack for the English label first), in „…“.
- A wrong or too long wording is changed with `tr_add.php --lang=de --replace` in a small PR; a button that breaks is fixed in the wording, never in the screen's code.

## Which word was chosen where the steps had two?
- Packing slip=Packzettel; Lieferschein is only the delivery note and the waybill. A care plan sold for a house, a website or an app=Wartungsplan ("Home Care Plan"=Wartungsplan fürs Haus); Pflegeplan is a person's nursing care. `tests/lang_pack_german_words_test.php` holds both.

## Why does a German count never keep {suffix:N}?
- `{suffix:N}` is filled with the English plural ending (`s`), so a German wording keeping it printed "4 Produkts", "6 Bereichs" (seen on the dashboard in DE9). The 136 wordings that kept it now drop it and show the German plural in brackets: `Produkt(e)`, `Seite(n)`, `Bestellung(en)`, `Link(s)`; after vor/nach/um the dative `Tag(en)`; `Datensatz/-sätze`, `Wort/Wörter`.
- A new German wording never keeps `{suffix:N}`; `--check` does not flag it, since dropping is allowed and keeping is not a broken key.

## What did the screens show at 1440 and 390 px?
- DE9 looked at the dashboard, Site Settings panes, an order, All My Pages, the designer and a Workspace channel on the sandbox: no button or table head broke. The designer palette's three tabs (Komponenten, Geteilt, System) are cut with an ellipsis, as Components, Shared, System are in English; the wording was left.
- German runs about a third longer than English; table heads use abbreviations where the term list allows (MwSt., Nr.).
- On a phone two list faults showed in German first and were fixed for every language (#12766): the View Orders status select had no width left beside "Sortieren nach", and a two-line card label ran over the next row.

## How are the short month names written?
- As German dates abbreviate them: Jan., Feb., März, Apr., Mai, Juni, Juli, Aug., Sept., Okt., Nov., Dez. (#12766); `tests/lang_pack_german_months_test.php` keeps them one way.

## Which words were settled on the screens?
- Custom form=Eigenes Formular; Menu item=Menüpunkt; Back order=Nachbestellung; Referral source=Herkunftsquelle: [[wording-read-on-screens]].
