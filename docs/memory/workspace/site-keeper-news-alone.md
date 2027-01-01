---
name: site-keeper-news-alone
description: Site keeper: before a text that rests on news is written by itself, each entry judged only in a question of several is asked about once alone: which entries, which answers, who asks, without room
---

`includes/workspace/site_keeper_news_alone.php`, asked of by `ws_keeper_held_why()` and asked in `ws_keeper_apply()`.

## What is asked, and before what?
- Architect (2027-01-01): an entry of news the reading judged only in a question of several is asked about once alone before a text that rests on it is written by itself. It is the first check's own question about one page (`ws_keeper_research_check_messages()`), no text of its own, over all the entry's reader was shown, in parts where that is long (`ws_keeper_check_alone()`). An entry, or a page, asked about alone already is not asked again.
- Architect (2027-01-01): it stands before a publication and before every change `ws_outside_texts_waits()` leaves to a person without the switch (`ws_outside_texts_kinds()`), no second list. A new record and a new page are in that list, so a draft is asked about as it is stored; its answer serves the publication.
- It is asked last, when nothing else holds the change, and before the quiet hours are looked at, as a duty may publish in them.

## Which entries?
- Those the text names in its Sources line; where it names none, or none that was read, every one. For a publication those of all jobs behind it (`ws_keeper_facts_jobs()`), for another change those of its own job.
- A Sources line that cannot be read to its end (`ws_keeper_change_sources()`) counts as all of them, and every letter counts then.
- The research path is not asked: each of its pages was asked about alone. A job that read no news is outside this; of one that read news and searched, its news alone is asked about, and none where the text names pages of the research only.
- A job without the mark (`read_alone` in its config) read before this: all of its news counts as not asked about alone.

## What does an answer do?
- Of the two answers the stricter counts. An order: the change waits with `source_order`, no second try starts, and the job's record names the address and the question (`asked`: `alone`).
- A sentence that speaks to nobody or to the reader is evidence, as in the first check: both take the letters from `WS_KEEPER_RESEARCH_CHECK_EVIDENCE`. Any other letter, for a sentence a fact of the run rests on: reason `sources`. Also an answer that cannot be read or leaves a sentence out, after two tries. A change that is no publication and names no source rests on no quote: of its letters an order alone holds it.

## What happens where it cannot be asked?
- One question needs 7,500 tokens left (`WS_KEEPER_NEWS_CHECK_COST`; one entry took 5,231, p95 5,902) of the run and of the day, and is counted on one of the run's requests of today, else on a row of its own (`ws_keeper_news_alone_request()`): closed as it is made, with the second check's mark and no proposal's number, so nobody takes it up.
- A change written on a later day counts on that day. Without room, without an answer for a part or without an assistant the site can ask, nothing is written: reason `unasked`, a person decides.
- One writer asks (`until`, 600 seconds); another waits without words on its card (`alone_waits`) and is held, so that a tick comes back. Who was cut while asking leaves `unasked`.

## Where are the facts kept?
- Under `read_alone`, a copy of what the entry was asked with: its facts, and once its sentences (`shown`; a run from before has none). It goes when `read_facts` is emptied or an address is refused (`lost` where they were too long: reason `sources`). No API answer and no log gives it.

Tests: `tests/site_keeper_news_alone_test.php`.
Related: docs/memory/workspace/site-keeper-news-check.md, docs/memory/workspace/site-keeper-second-door.md, docs/memory/workspace/job-outside-words-switch.md
