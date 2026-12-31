---
name: site-keeper-whole-sentences
description: Site keeper: each quote from outside goes to its checks with the whole sentence around it (site_keeper_sentences.php): how it is found, when a fact is left out
---

## What does a check judge a quote by?
- Architect (2026-12-31): by the whole sentence it stands in, cut by the site out of the source's own text, never by the reading call's piece alone. A sentence that speaks to a writer, an editor, an assistant or the article, or says what to write, reports nothing, and what is told inside it is not the source's either.
- The rule is one text for all: `ws_keeper_sentence_rule()`, in the second check, beside the quotes of own articles and in the research pass's check. The reading call has it as well: no fact is taken out of such a sentence.
- The words around the quote prove nothing: a claim still needs the quote itself.
- The run that writes is not given the sentence; it sees its fields as before.

## Where is the sentence found?
- `ws_keeper_source_checked()` keeps it as `sentence` beside `fact` and `quote`, for every reading: news and blog, a research page, own articles. '' means the quote is the whole of it.
- Every sentence a quote runs over is taken, and those of every other place the same words stand; one that speaks to the writer is enough.
- An end is a full stop, `!`, `?`, `…` or a line's end. Where that is not sure the sentence goes on, as too much is read rather than too little: after a short form ("Dr."), a letter, a number of up to three digits, inside 3.5 or 31.12.2026, inside quotation marks, before a small letter, and at a line's end after `:` `,` `;` or a dash.

## When is a fact left out?
- Its sentences are longer than 800 characters together (`WS_KEEPER_SENTENCE`): nothing is judged on a cut one.
- The site itself read the text not to its end (a page over 64 KB, a feed entry over 1,000 characters, an own article over 6,000) and the quote stands in the last sentence.
- Measured on public feeds and pages in five languages with this code's own sentences: feeds, 708 sentences, none over 600; whole pages, 4,281 sentences, 99.6% up to 600 and 99.7% up to 800 (confirmed 1, 2026-12-31). What is longer is mostly a speech between quotation marks.
- A job that read its sources before this has quotes without a sentence: its publication waits for a person (reason `sources`), and own quotes kept so are not handed over.

## What does it count against?
- The sentences count in the 40,000 characters of the second check (`WS_KEEPER_SECOND_FACTS`) and the 8,000 of own quotes, not in the research sheet's room.

Tests: `tests/site_keeper_sentences_test.php`.
