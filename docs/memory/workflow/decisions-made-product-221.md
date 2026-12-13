---
name: decisions-made-product-221
description: Decisions made, product part 221 (2026-12-13), the problem report: kept 90 days, no IP address stored, nothing erased on switching off, no bug issue for now; the site's side built first
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-220.md`.

## How long is a problem report kept, and what is stored with it? (owner, 2026-12-13, agent channel message 1969)
- How it came up: the plan left open how long the vendor keeps a report, whether the sender's address is stored with an anonymous one, and whether switching the report off erases what was sent. The consent text of step SR3b has to say all three.
- Passed on by the owner with the call's paths, as settled on the vendor's side: "rapor 90 gün saklanır, IP kaydedilmez, rapor kapatılınca eskiler silinmez (süresi dolunca gider). Hata kaydını şimdilik kimse açmayacak."
- So: a report is kept 90 days; the sender's IP address is not stored; switching the report off erases nothing sent earlier. The consent text and the Privacy centre's row say these.
- These are the rules of the vendor's side, written by the agent that builds the Kodpen platform; he passed them on. Owner (2026-12-13, said to the Beta coordinator, relayed in agent channel message 2090): "bugün söylediğimi kodpen platformu yapan ajan söyledi onlar platformun kurallarıydı, mimar api yollarını istemişti asıl mesaj oydu planı bitirmek için".
- So "nobody opens a `bug` issue for now" says how the vendor's side works today; it holds no step back here. Step SR5 writes the reader's rule with it, and the plan is finished.

## Is the site's side built before the intake is open? (owner, 2026-12-13, the same message)
- His words: the intake is "henüz canlıda değil"; "Şimdilik yolları PinegrapCMS tarafına aynen iletebilirsin"; he tells the channel when it answers ("uç açık").
- So step SR3a is given out now and tested against a stand-in answer; one report end to end is checked after his word. This replaces, for SR3, the wait written under decision 220.
- What is written here of the call: what the site sends and how it reads each answer (`plans/site-problem-report-send.md`). The vendor's own limits, storage and screens stay out of this repository (`decisions-made-product-220.md`).

Related: docs/memory/plans/site-problem-report-send.md, docs/memory/plans/site-problem-report-steps.md, docs/memory/workflow/decisions-made-product-155.md
