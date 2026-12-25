---
name: architect-verifies-before-asking
description: Before the architect asks the owner: the question read in code and memory, complete options, global first; no question asked twice; taking an own poll back
---

## What did the owner ask for?
- Owner (2026-12-24, agent channel message 7036): "işçilerin soru ve önerilerini olduğu gibi bana taşıma, bu soruları doğrula ve en iyi seçenekler ile sor kapsam genişlemesi sorun değil ama 2 gün sonra aynı yere geri dönmek zorunda kalmayalım. Birde yazılımı global ölçekte olduğu sık sık atlamiyor ve Türkiye pazarına gibi bakılıyor bu global öncelik mottosu atlanmasin"
- So a worker's or a coordinator's question is never carried to him as it came.

## What does the architect do with a question before it becomes a poll?
- Reads the claim in the code and in memory. A premise that does not hold is corrected in the answer to the asker, and the options are built from what the code does. On 2026-12-24 a question on a designed form's addresses rested on "the notification address is kept in the design"; it is kept in the page's form row, which gave a third and better option.
- Writes the options whole: what each changes for running sites, its cost, and the one recommended. A wider scope is fine when it saves coming back to the same place two days later.
- Global first: a rule of one country (a tax, a document, a payment habit) is that country's rule and never the default. The question says what holds in several markets when the answer depends on it.
- What follows from an answer he already gave is settled by the architect and told to him, not asked again.

## How is a question kept from being asked twice?
- Before a poll: the topic is searched in `DECISIONS.md` and in the architect's own list of what memory is still owed. On 2026-12-24 a poll repeated one answered the same morning and built in a PR; a coordinator noticed.
- A poll of the architect's own that should not stand is deleted with `DELETE workspace/messages/<message id>` on the Site API, and the owner is told why in one line.

Related: docs/memory/workflow/architect-asking.md, docs/memory/workflow/architect.md
