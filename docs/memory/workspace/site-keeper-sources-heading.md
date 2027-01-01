---
name: site-keeper-sources-heading
description: Site keeper: which heading over the sources of an article the site recognises ("Source", "Sources", Kaynak, Kaynaklar, Quelle ...), in which language, and why a good article was refused twice
---

## Which heading counts?
- A word for several sources, wherever it stands in the text: sources, kaynaklar, kaynakça, quellen, fuentes, fontes, fonti, bronnen, источники, المصادر. The last one begins the sources part.
- A word for one source: source, kaynak, quelle, fuente, fonte, bron, источник, المصدر. Architect (2027-01-01): only at the beginning of a line or a paragraph, followed by a colon, the end of the line or an address, as any sentence may hold the word. It is looked for only where no word for several stands in the text.
- Both lists stand together in `site_keeper_proof.php` (`WS_KEEPER_SOURCES_HEADS`, `WS_KEEPER_SOURCES_HEADS_ONE`); a new language goes into both.
- Of two lines that each begin with a word for one source, only what follows the last counts. Two addresses stand on one line.

## What is asked of the address?
- The same under either heading: it stands there, it was read in this run, it is not the list a news item stood in (`site-keeper-sources-own-address.md`), and one a search found says "found by a search, not checked".

## What is the run told?
- `ws_keeper_sources_rule()`: beside the facts of a source or a research page, that the text ends with a line that begins with the heading in the text's own language and a colon. The brief asks for the heading in that language too; the refusal adds the words the site knows.

## Why?
- The words for one source were not known. An article over one source was refused as if it named none, and passed only with the English "Sources" under a text in another language (10 of 10 runs, 2027-01-01): two turns of writing lost in each run, and a wrong heading for visitors.

## Who reads the sources part?
- `ws_keeper_change_unread()`, `ws_keeper_change_sources()` for the twins (`site-keeper-twins.md`) and, through it, the last question about news (`site-keeper-news-alone.md`): a text with a heading for one source is asked about the entries it names, as with one for several; before, such an article was refused and never came that far. What the second check is handed of the article does not depend on it; a test holds that.
- `ws_keeper_sources_end()`, for the addresses an article on the site had before (`site-keeper-second-sources.md`): there the first line that begins with either heading opens the part.

Tests: `tests/site_keeper_sources_heading_test.php`.
