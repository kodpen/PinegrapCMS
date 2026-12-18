---
name: decisions-made-product-253
description: Decisions made, product part 253 (2026-12-18): the score buttons of a survey's test e-mail open a test of the answer page that saves nothing (poll 305)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## What do the score buttons of a survey's test e-mail do? (owner, 2026-12-18, agent channel poll 305, channel message 3551)
- Owner (2026-12-18, agent channel message 3546, with a picture of a satisfaction survey's "Send me a test" e-mail): "anket epostası denemesi aldım tıklanmıyor seçenekler normal mi?"
- What was found: a test writes no answer row, so it has no token and its 1 to 5 buttons and "Don't ask me again" lead nowhere; the e-mail did not say that this is so because it is a test. A real send links each score.
- Asked with three choices: the buttons open a test of the answer page (the architect's recommendation), a line in the test e-mail saying the buttons work in a real send, nothing changes.
- Owner (2026-12-18): "Yanıt sayfasının denemesi açılsın".
- So: in a test e-mail each score button and "Don't ask me again" is a signed link that opens `feedback.php` in a test mode.

## What follows from it?
- The link names the survey and the person the test was sent to, is valid for 7 days and needs no sign-in. A link that expired or does not verify gets the page's real "not found" card.
- The page is drawn as a customer sees it (the chosen score, the comment box, the thanks, the review invitation), under a strip saying that this is a test and nothing is saved.
- Nothing is written: no answer row, no `feedback.received` event, no follow-up, no escalation, no "Don't ask me again" record, nothing in the results or the reports.
- Not chosen: "Yalnızca bir not eklensin"; "Olduğu gibi kalsın".
- Not built on 2026-12-18; given out as one worker step. Its PR corrects `platform/feedback-answer.md` and `ui/messages-area-survey-edit.md` and removes this line.

Related: docs/memory/platform/feedback-answer.md, docs/memory/ui/messages-area-survey-edit.md
