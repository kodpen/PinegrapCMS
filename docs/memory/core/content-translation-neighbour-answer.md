---
name: content-translation-neighbour-answer
description: Pinegrap AI gave a short text the translation of the text beside it (#22581): how the neighbours are sent now, how such an answer is seen, asked once more and marked suspicious
module: translate
---

## Why did a short text stand with its neighbour's translation?
- Each item was sent with the whole text before and after it, the text after it among the last words of the item, and a small model translated that one: nine of 1,946 texts on the test site (issue #22581). Three of them were not marked "Suspicious": the check knew only a length five times off or the source given back.

## What is a model sent now (PR #22587)?
- `pg_tr_ai_entry()` (`includes/translate/context.php`): id, `context` (page, kind, field, `text_before`, `text_after`), previous wording, glossary, format and, last, `text`. A neighbour is cut at `PG_TR_BESIDE_CHARS` (80) characters with "…". `pg_tr_ai_instructions()` says to translate only `text` and never the two neighbours.
- Pinegrap AI and the browser's language model (`chrome_ai`, `request` in `pg_tr_job_package()`) get this entry. The API's `where.before` / `where.after` (Claude) are whole, as before: the fault was not seen there.

## How is a neighbour's answer seen?
- `pg_tr_answer_is_beside()` (`engines.php`) compares the answer with the text before and the text after (`beside` of `pg_tr_package_items()`, never sent). The neighbour's translation is this run's answer, else the stored one.
- Sign 1: the answer has the words of the neighbour's translation, and is off its own source's measure (four words or more) or six words or longer.
- Sign 2, also for a neighbour not translated yet: twice as long as its source or under two fifths of it, with the neighbour's length instead. An abbreviation written out is spared this one.
- Not a sign: few words shared by two labels ("Adınız" and "Gönderen adınız" are both "Your name"), neighbours with the same words, the source given back. Chinese, Japanese and Korean characters are counted for the letters they stand for.

## What happens to such an answer?
- `pg_tr_ai_batch()` asks once more for the doubtful texts alone, without context; never more than two calls a batch, one for an ordinary batch. An answer out of all proportion in length is asked again too.
- Still no better, or the second call failed: the answer is written with `suspicious = 1` (`$doubtful` of `pg_tr_accept_result()`), so "Approve all" leaves it out. The browser's model is not asked again; its answer is only marked.

## What is not seen?
- Two short labels with each other's translation: nothing but the meaning tells them apart.
- A neighbour whose stored translation is itself wrong and of about the same length can put the mark on the right one.
- Texts written before the fix are not looked at again: "Suspicious" and the search on Translations find them, "Translate again" renews them.

## Where is it tested?
- `tests/translate_neighbour_answer_test.php`; a stand-in answers instead of a model.

Related: docs/memory/core/content-translation-result-check.md, docs/memory/core/translate-engines-hunt.md
