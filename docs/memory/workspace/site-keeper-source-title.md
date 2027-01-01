---
name: site-keeper-source-title
description: Site keeper: the title of a page that was read is words of that source for the last check, once the check for orders passed it
---

## Why does the last check read a page's title?
- An article that said what a source's title says was held as `unsourced`, as the check had the quotes alone.
- Architect (2027-01-01): a title is handed over as source text, so it is evidence like a quote; where it and a quote of the same address say different things, the quote counts. It is data only after it passed the same question about orders as a quote, because it is a stranger's text.

## Which titles?
- Of a web page the `<title>` and the first main heading, once if they are the same (`ws_keeper_source_titles_asked()`). One of 300 characters was cut at the reading and is left out.
- None of a feed: the first line of an entry stands in its text and can be quoted.

## How is it asked about?
- With the page's sentences (`ws_keeper_research_check_sentences()`), last and whole: a title is not split. Of a long page it stands in the last part; where that is full, in one more, which is a question of its own.
- Which text it speaks of is asked as of a sentence (`site-keeper-check-texts.md`), and the code gives the letter by it.
- An order in it ("w") takes the page's facts, and in research those of its host, as an order beside a quote does.
- A rule for texts, an undecided one or one the check did not answer for takes the title alone: the facts stay, the run's record names no line for it. Words that stand in the page's text as a sentence too are judged as that sentence.

## Where does it stand?
- `title` on the first fact kept of its address, a line for each title: in `research.sheet` and in `read_facts`. It goes when the page's facts go.
- `ws_keeper_facts_text()` tells it on the line "Title of the page:" under the address. The writer is told nothing of it.
- It counts in the 40,000 characters of the facts; where it does not fit, all titles are left out before an article waits (`ws_keeper_facts_whole()`).
- The mark of a yes (`ws_keeper_facts_marked()`) holds the titles. It is made of the change's own facts: titles left out for the facts of other changes do not change it.
- A job without titles is checked as before; a missing title holds nothing.

## How is it counted in a run?
- Passed: `title` in `read_facts` of the job's config. Read: `read_titles` there, every main heading and the entries of feeds among them.

Tests: `tests/site_keeper_source_title_test.php`.
Related: `site-keeper-second-facts.md`, `site-keeper-own-words.md`, `site-keeper-news-read.md`.
