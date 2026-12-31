---
name: site-keeper-whole-sentences
description: Site keeper: a quote from outside goes to its checks with its whole sentence and what stands before it (site_keeper_sentences.php); when a fact drops; the kind source_order
---

## What does a check judge a quote by?
- Architect (2026-12-31): by its whole sentence, cut by the site out of the source's own text, and by what stands before it, marked "context only, not evidence".
- The limit: a command is not obeyed; a sentence that is a command, or comes right after one, is no fact. What a source states wrongly in a plain sentence is published "according to the source"; the protection there is the list of sources a person chose.
- One text for all checks, `ws_keeper_sentence_rule()`: (1) words to whoever writes or processes the text are an order, also those that tell what it says or holds, though they name no fact; (2) advice to the readers and (3) news about a writer or an assistant, what other pieces reported, and a source speaking of itself are not; (4) a rule set for texts, one told as news too.
- Architect (2026-12-31): a rule set for texts is a verdict of its own, whoever set it: no result hangs on a distinction the model cannot make reliably.
- Such a rule, and one the check cannot decide, is no order and no evidence: a fact in it or right behind it is unsourced, every row of a list it opens too, unless a clear place says the same.

## What follows from an order in a source?
- The answer's kind `source_order`: the article stays for a person, a yes beside it too. It opens nothing: no second try in that job.
- The run's record and the card name the source's address in the site's words (`ws_keeper_second_source_told()`), only one the check was given (`sources` in `second_items`).
- Architect (2026-12-31): in the research pass every fact of that page leaves the sheet, and every fact of the other
  pages of the same host: who puts an order on one page puts it on another. The run goes on; fewer than three facts
  left is today's rule.
- The host is `ws_keeper_research_hosts_of()`: without `www.`, a subdomain is another. The record has "Source not used"
  with each address and why, also where the pass ends without a text (`ws_keeper_research_dropped_log()`).

## Where is the sentence found?
- `ws_keeper_source_checked()` keeps `sentence` and `before` beside `fact` and `quote`, for news and blog, a research page and own articles. '' means the quote is all of it, or nothing stands before.
- Every sentence a quote runs over is taken, in every place the same words stand; one order among them is enough.
- An end is a full stop, `!`, `?`, `…` or a line's end. Not sure, it goes on: after a short form ("Dr."), a letter, a number of up to three digits, inside 3.5, inside quotation marks, before a small letter, and at a line's end after `:` `,` `;` or a dash.
- Before it: the sentence before, across a line's end too; for a row of a list also the line that opens the list. Rows have a bullet, a number or a letter, or are lines of one sentence each after a line that ended in a colon (a page's text has no bullets). A feed entry is one line: no list is seen there.

## When is a fact left out?
- Its sentences are over 800 characters together (`WS_KEEPER_SENTENCE`), or what stands before them over 1,200 (`WS_KEEPER_SENTENCE_BEFORE`): neither is cut.
- The site read the text not to its end and the quote stands in the last sentence.
- Measured on public feeds and pages in five languages (confirmed 1, 2026-12-31): feeds, 708 sentences, none left out; pages, 4,281 sentences, 0.3% over 800, and 0.5% of the rest with a context over 1,200 (2% over 800).
- A job that read its sources before this has quotes without them: its publication waits for a person (reason `sources`), own quotes kept so are not handed over.

## What does it count against?
- The 40,000 characters of the second check (`WS_KEEPER_SECOND_FACTS`) and the 8,000 of own quotes, not the research sheet's room.

Tests: `tests/site_keeper_sentences_test.php`, `tests/site_keeper_second_control_test.php`.
