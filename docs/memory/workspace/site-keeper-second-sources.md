---
name: site-keeper-second-sources
description: Site keeper: the source addresses and the AI note that end a live article; which count as old for the second check, and why a change that takes a source away waits for a person
---

## Which source addresses count as old?
- Those under the sources of the article on the site before the run that still stand under the sources of the new text, letter for letter (`ws_keeper_sources_compared()`). One letter, a slash or `http` for `https` makes another address. A link counts where it leads, not by what it is called.
- Its sources begin at the first line or paragraph that begins with a heading for one or for several of them (`ws_keeper_sources_end()` in `site_keeper_proof.php`, the words in `site-keeper-sources-heading.md`). So "Kaynak:" may become "Kaynaklar:" and the old address stays old. Where no line begins so, what follows the last word for several counts.
- The check gets them beside the item (`WS_KEEPER_SOURCES_KEY`), by the same conditions as an old sentence (`ws_keeper_stood_on_site()`). It is told that they need no reading by this run and are no source of a new sentence.
- Why: a keeper's own article ends with a "Sources:" line. The check held clean news back because "this run did not read" the old address.

## What of a change that takes a source away?
- Architect (2027-01-01): it is never applied by itself. Code compares the two lists; no model is asked.
- It goes back to the writer once for an article in a run, with the address named (`ws_keeper_sources_refused()`, the mark is `keeper_sources` in the job's config), before it is asked about a source's own words (`site_keeper_own_words.php`). Gone again: it waits for a person (`ws_keeper_sources_held()`, code `source_gone`).
- A list that cannot be read counts as taken away. Only articles visitors read are meant.
- Accepted: a duty that means to replace a dead source waits for a person too.

## What of the sources and the AI note after news at the end?
- They stay old whatever stands before them (`ws_keeper_sources_places()`), where they stood there letter for letter:
  - the line of sources: the heading, for one or for several, then nothing but addresses and links outside the site, and the sentences right after it that are only such links. Any other word or number makes it a sentence like the rest;
  - the note: the whole sentence is `ws_keeper_mark_said()`, the site's own text in the article's language.
- A word or an address added to one of them makes that sentence new. The end of a text is no unchecked door.
- An old sentence after the line of sources hangs on what stands before the line.

## What is the writing run told?
- News at the end goes before the line of sources and the note; the sources stay where they are, a new one is added beside them (`ws_keeper_stood_writer()`).

Tests: `tests/site_keeper_second_sources_test.php`.
Related: docs/memory/workspace/site-keeper-second-news-place.md
