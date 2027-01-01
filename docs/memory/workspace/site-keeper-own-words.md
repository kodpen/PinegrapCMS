---
name: site-keeper-own-words
description: Site keeper: an article with 15 words in a row of its source goes back once, then waits for a person; what counts as a word, how much may be quoted
---

## Why is it measured?
- In a count with a real model 26 of 26 articles shared 12 words or more in a row with their source, 13 shared 20 or more, the longest run was 34.
- Measured by the site, without a model (#24087): `site_keeper_own_words.php`, `WS_KEEPER_OWN_WORDS` = 15.

## What is compared?
- The article (every text field, one after the other) with the quotes of `read_facts`, those of one address joined in the order of the list, as the reader splits a long sentence into several; with the whole sentences they stand in, joined too; and with the descriptions of its pictures from 25 letters on (`source_pictures`, `alt`).
- Not with the fact or the title of a list: those are the reading model's own words.
- Letter case, punctuation, tags, entities, line breaks and paragraphs count for nothing; I, ı, İ and i are one letter. Another figure is another word. A long official name or a list of names counts like any other words.
- Chinese and Japanese are written without spaces: 25 letters stand for 15 words, 50 for Thai, Lao, Khmer and Burmese (`WS_KEEPER_OWN_WORDS_WEIGHT`).
- Only what the run writes: a run that stood in the record before is left out.

## What of the title?
- A title that is the same as the source's (`<title>`, a main heading, or a feed entry's title; `read_titles`) goes back in the same going-back, alone too, and is never a reason to wait.
- `read_titles` is untrusted text: from it nothing goes to an assistant or a card (`site-keeper-source-title.md`).

## What is a quotation?
- A closed `<blockquote>` or `<q>`, or the text between two marks of one kind within one paragraph, in the marks of every language pack. A mark that is not closed there makes none.
- Architect (2027-01-01): of one source page 300 characters in all may stand in an article's quotations (`WS_KEEPER_OWN_WORDS_QUOTED`), because a limit for each quotation is passed by cutting a paragraph into short ones. They fill the room in reading order; the one that passes it and those after it count like any words, neighbours as one run.
- Only what stands in that source is counted: five words in a row, or a shorter quotation whole. What the record held before takes of the room and is no reason to wait.
- Whether it names its source is not checked: the site cannot tell a name reliably.

## What happens at 15 words or more?
- The writer's note says the rule in one sentence (`ws_keeper_source_short()`), on both ways: news, and the run that researches.
- `ws_keeper_call_refused()` sends the proposal back with every passage named: once in a job for what is new, once for each record that exists (`own_words_back` in the job's config). It needs three turns and the tokens of two; without them nothing is sent back.
- A publication that still has such a run waits for a person (`own_words`), or `own_words_quoted` where quotations alone are too long, asked before the second check is paid for. It is laid beside the sources of every job that wrote the text. What could not be measured waits too (`own_words_unread`).
- A draft is written, and its card says it (`ws_keeper_own_words_told()`).

## How is it counted in a run?
- `ws_assist_log` lines: `refused` with why `own_words`, `words` (0 for a title alone), `title` 0 or 1 and `quoted` (sent back); `not_applied` with why `keeper_own_words` or `keeper_own_words_quoted`, `own_words` and `quoted` (held), or why `draft` (written, said on its card).
- `quoted`: characters quoted of one source, above 0 only where a passage beyond the 300 was a reason.
- Articles written with a source's title: the change ids in `own_words_titles` of the job's config.
- Tokens of a run: `SELECT assist_job_id, SUM(tokens_in + tokens_out) FROM ws_ai_requests GROUP BY assist_job_id`.

Tests: `tests/site_keeper_own_words_test.php`.
Related: `site-keeper-short-source.md`, `site-keeper-second-door.md`, `site-keeper-second-facts.md`.
