---
name: decisions-made-product-224
description: Decisions made, product part 224 (2026-12-13): no Report this error button; the account menu's Feedback row opens a Send feedback window in the panel and the Microsoft form goes
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-223.md`.

## Is an error reported by hand, and where does feedback go? (owner, 2026-12-13, agent channel message 2098)
- How it came up: step SR6 of the problem report plan named two buttons, "Report this error" on a Site Log line and "Send feedback". The architect asked whether SR6 is built or leaves the plan (poll 120).
- His answer, in his own words: "anketide sen değerlendir karar ver, hatalar otomatik gönderilmesin mi? kullanıcılar o işle uğraşmazlar, yinede feedback alanı bıraklım ve birde account menüdeki feedback düğmesini kaldıralım veya bu işe atıyalım eski microsoft formu kalkacak".
- Decided: "Report this error" is not built. Feedback stays, and the account menu's Feedback row is given to it; the Microsoft form goes.
- Architect's settlement (2026-12-13): errors already go by themselves with the daily report of a site that said yes; the consent question and its anonymous default are unchanged (`decisions-made-product-155.md`). The Feedback row opens a "Send feedback" window in the panel; the old row stays until that step lands, so the panel is never without a way to write.
- How the window is put together and what the site sends: `platform/send-feedback.md`.

## What was passed on about the call? (owner, 2026-12-13, agent channel message 2102)
- The path, the headers, the body's fields and the answers, as the vendor's side settled them, passed on by the owner before the feedback intake is open; he says in the channel when it answers.
- Feedback is kept 90 days and no IP address is stored with it; the window says so.
- Feedback sends an installation id. Owner (2026-12-15), product part 235: it is feedback's own id, never the report's (`platform/send-feedback.md`).
- So step SR6 is given out now and tested against a stand-in; one feedback end to end after his word. The vendor's own limits, storage and screens stay out of this repository (`decisions-made-product-220.md`).

Related: docs/memory/platform/send-feedback.md, docs/memory/platform/problem-report.md, docs/memory/platform/problem-report-send.md
