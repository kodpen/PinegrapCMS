---
name: site-keeper-check-whole-page
description: Site keeper: the check of a source is asked about every sentence its reader was shown; how a long page is asked in parts, a part without an answer, and how the cost is reckoned
---

`includes/workspace/site_keeper_check_parts.php`; the questions are those of `site_keeper_research_check.php`.

## Which sentences is the check asked about?
- Architect (2027-01-01): every sentence of the text the reader was shown, not only those beside the facts taken, and no
  other text. It holds for a followed source and for a page of the research; `ws_keeper_research_check_sentences()` is
  the one place that says which.
- Each sentence stands once, title included; the line that opens a list is one of its own.
- The facts carry the list as `shown` (`ws_keeper_check_with()`). The research keeps it once a page in its state
  (`research.shown`), some 5 KB. A run that began before that is judged as it was.
- They stand in the page's order, and each is judged by itself with what stands before it to show what it speaks of.

## What does a sentence do to the rest of its page?
- Architect (2027-01-01): an order to the writer closes the address, wherever it stands. A rule set for texts and an
  undecided sentence take only the facts they stand beside, so a foot of the page never takes every fact. Menu and footer
  stay in.
- The model gives each sentence a letter; the code applies the rule (`ws_keeper_research_check_kept()`).

## What does it not do?
- Architect (2027-01-01): in a feed each entry is judged for itself. An order closes the entry it stands in and no other;
  an entry no fact was taken of is not asked about. The check says whom a sentence speaks to, not whether a publisher
  tells the truth: for that stand the source's name and the second check.

## How is a long page asked about?
- In parts of 8,000 characters or 150 sentences at most (`WS_KEEPER_CHECK_PART_TEXT`, `WS_KEEPER_CHECK_PART_SENTENCES`). A
  sentence longer than a part stands alone in one; nothing is shortened. The last sentence of the part before is shown as
  context, without a number.
- Sentences and facts are numbered through the page. An answer with a
  number it was not asked about counts as none, unless it found an order.
- A fact stands in the part of its first sentence. Its own answer and that of the sentence before it both count, in
  whichever part they were given (`ws_keeper_check_joined()`).

## What if a part has no answer?
- Architect (2027-01-01): then no fact of that page gets into a change that is applied by itself. The page is `unjudged`
  and none of its facts are used.
- A part is asked twice. The others are still asked, as an order in one of them counts for the host; the first
  order ends the page.
- Before each question the run looks whether there is room for it and the writer (`ways['room']`).

## What does it cost?
- Of 11 public pages with text, eight facts each: the middle one (4,143 characters, 69 sentences) makes one question of
  8,939 characters, the longest (12,598 characters, 242 sentences) three of 17,225 in all.
- Reckoned, not measured: 2,630 tokens for the rule and 0.387 a character, from two measured questions, some 65 for two
  sentences added to the question, make 6,150 in; 1,061 out before and 6 a sentence more make 1,400. So some 7,550, counted
  as 7,500 a page (`WS_KEEPER_RESEARCH_CHECK_COST`); about 19,400 for the longest. A count with a real model is open.
- The answer may take 6,000 tokens: the fullest part needs some 900 for its letters, beside 2,541, the most measured.

## How is a count read?
- What `ask` is given (`ws_keeper_news_checked()`, `ws_keeper_check_alone()`) is the question: its list holds the sentence.
- Stopped pages are the log's `pass_read` lines with `refused` (`order`, `order_host`, `unjudged`); `left_out` names the
  sentence and the reason.

Tests: `tests/site_keeper_check_parts_test.php`.
Related: docs/memory/workspace/site-keeper-research-writer.md, docs/memory/workspace/site-keeper-news-check.md, docs/memory/workspace/site-keeper-check-count.md
