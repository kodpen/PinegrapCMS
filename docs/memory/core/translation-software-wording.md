---
name: translation-software-wording
description: How a text without a translation on a translated page is told from the software's own wording (lang() in a widget): the store first, then the language files; what each costs
module: translate
---

## When is the question asked?
- `pg_tr_render_text()` finds no translation: a text the site has not translated yet counts as missing (`visitors/translation-index-verdict.md`), a wording a widget wrote with `lang()` does not. `pg_tr_render_software_text()` tells them apart.
- Only for the page's own words: under `pg_tr_render_scope('data')` (`pg_tr_data_text()`, a list's records) it is not asked. No verdict reads `data_total`, so a software wording there stays counted in it.

## In which order?
- The store first (`pg_tr_untranslated_in_use()`): a text in use for anything but the interface (`translation_uses.owner_type <> 'ui'`) is the site's, whatever it reads. The wording is then not read.
- The first ten such texts of a request (`PG_TR_UNTRANSLATED_SINGLE_READS`) are one indexed read each; the next reads the hashes of all the language's untranslated texts at once. With 20,000 untranslated texts that read took 17 ms against 0.2 ms for one text, and the hashes held 3 MB.
- Then the wording (`pg_tr_software_wording_known()`): the text as it stands in the shards, one file at a time and none decoded (1 to 7 ms, 2 MB at most). Only a text not found there (a wording with a value filled in, a text of neither) builds the whole index, once a request.
- The index keeps a plain wording as eight bytes of its hash and a filled one as one string: 5 MB held for two languages, 32 MB before. With OPcache it is built from `pg_lang_map()`, whose array lies outside the request; without it, from the files one by one.

## What did it cost before?
- One untranslated text loaded two languages' maps (21 MB each) and the index: most pages of a site whose translation is not complete, and each untranslated name in a mail (PR #21004).
- A help page of the store template in German, PHP 8.3, no OPcache, peak MB and time, before and after:

| Page | Before | After |
|---|---|---|
| Fully translated | 92.6, 0.60 s | 92.6, 0.60 s |
| One text missing | 156.9, 0.93 s | 92.6, 0.60 s |
| Nearly all missing (88) | 156.7, 1.04 s | 95.4, 0.63 s |
| Plain software wordings in it | 156.9, 0.93 s | 93.1, 0.61 s |
| One with a value filled in | 156.9, 0.95 s | 103.5, 0.86 s |

- The refund e-mail in German with two untranslated product names, no OPcache: 155 → 89 MB, 347 → 11 ms.
- With OPcache the same page with one text missing: 39.2 → 2.7 MB, 292 → 103 ms.

## What still builds the index on every request?
- A text a page draws that neither the store nor the wording knows, such as an attribute a widget writes in fixed English.

Tests: `tests/untranslated_text_wording_test.php`, `tests/language_added_later_test.php`.

Related: docs/memory/visitors/translation-index-verdict.md, docs/memory/core/language-added-later-hunt.md, docs/memory/core/lang-compiled-cache.md
