---
name: seo-generic-link-text
description: Generic link texts ("tıkla", "read more"): one word list, one fold of the dotted and dotless i and the edge arrows, the same answer in the SEO structure check, the a11y rule and the editor
module: seo
---

## Where is a link text checked for being generic?
- `seo_structure.php`: `pg_seo_is_generic_anchor($text)` gives the `link_generic_anchor` finding (Pages list › Details › SEO › "HTML Structure").
- `includes/fn/a11y.php`: `pg_a11y_rule_link_generic()` calls the same helper (WCAG 2.4.4).
- `assets/js/style_designer.src.js`: the visual editor's `link_generic` check (`seo: 'link_generic_anchor'`).

## Where is the word list?
- `pg_seo_generic_anchor_texts()` in `seo_structure.php`. The editor's check carries a copy of the same words plus "this"; a word added to one is added to the other.

## How is case folded?
- `pg_seo_fold_anchor_text()`: I, İ and ı all become i, whitespace runs become one space, then `mb_strtolower()`. Both sides (the list and the link text) are folded.
- Why not `mb_strtolower()` alone: it makes I into i, so "TIKLA" never met "tıkla" and "DEVAMINI OKU" was no finding (left by the SEO structure hunt, `seo-structure-hunt.md`).
- Why not a Turkish-only fold (I to ı): English capitals would break, "CLICK HERE" would read "clıck here".
- The editor folds the same way (`/[Iİı]/g` to `i` before `toLowerCase()`).

## What happens to arrows and ellipses around the text?
- `pg_seo_anchor_edge_chars()` (`.…:»›>→`) and whitespace are stripped from both ends by `pg_seo_trim_anchor_text()` before the fold, so "DEVAMINI OKU →", "Daha fazla…", "» Detaylar" are generic; "KIŞ İNDİRİMİ →" is not.
- The a11y rule calls the same trim; it used its own `trim()` byte list, so it flagged them while the SEO check and the editor did not (#16407).
- A regex, not `trim()`: `trim()` takes bytes, and the multibyte characters in the list would cut bytes off other letters.
- The editor's `fold` carries a copy, `[\s.…:»›>→]`; `tests/seo_structure_hunt_test.php` fails when the copy and the PHP list differ.

## What do the tests cover?
- `tests/seo_structure_hunt_test.php`: "DEVAMINI OKU", "TIKLA", "Tıkla", "READ MORE", "CLICK HERE", "İNCELE" are findings; "KIŞ İNDİRİMİ ÜRÜNLERİ" is none.

Related: docs/memory/visitors/seo-structure-hunt.md
