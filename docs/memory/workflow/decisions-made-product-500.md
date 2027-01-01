---
name: decisions-made-product-500
description: Decisions made, product part 500 (2027-01-01): the dashboard's Assistant card tells every assistant of a site, offers all four when none works, gives a job to any of them, shows the allowance left
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-499.md`.

## Is the Assistant card still built around Claude? (owner, 2027-01-01, agent channel message 14484)
- Owner: no. "asistan kartı claude ile çalışıyordu o yüzden kurgu onun üzerineydi ancak son değişiklikler ile birçok seçim geldi ancak premium lisansı olanın zaten claude veya diğerlerine bağlaması önem sırasında biraz geri düştü o yüzden asistan kartını baştan çiz ve sun yetenekleri yazılımın son haline uysun."
- So the card's shape hangs on "an assistant is ready", whichever it is, and the header chip names that one. The "Claude is not connected" notice at the top goes, and with it the sentence that no daily summary is written until Claude is connected: any ready writer writes the digest (`ui/dashboard-v2-ai-card-digest.md`).
- It replaces "Claude off: a notice at the top says so" of 2026-11-21 (`decisions-made-panel-13.md`). The rest of that part stays: the chat while an assistant other than Claude can be asked, and the short note on agents while none is connected.
- What also stays: the card keeps the digest and its field opens the docked column (`decisions-made-product-234.md`).

## What does the card show when no assistant works? (owner, 2027-01-01, message 14494)
- Owner: "ayrıca hiç bir yapay zeka bağlı değilse tüm seçenekleri sunsun".
- Four tiles of one weight: Pinegrap AI, a model assistant, Claude, an agent. Each says in a sentence what it is and leads to its place in Site Settings › Assistants and agents. The pitch for Claude alone goes.

## Which drawing was approved? (owner, 2027-01-01, message 14564)
- Refused first (poll 14488): a mock drawn by hand to look like the panel. Owner: "gerçek panel ve modern tasarımla çiz bu bana varsayımsal çizim havası verdi". Why: a drawing that is not made of the product's own parts reads as a supposition (`drawing-is-real.md`).
- Then the card in the product's own stylesheets, shown as pictures (the files of message 14556). Owner: "çizimleri gördüm onaylıyorum görsellerle bir plan hazırla ki işçiler doğru yapsın".
- The drawing: `ui/dashboard-v2-ai-card-drawing.md`. The plan: `plans/assistant-card-redraw.md`.

## Which two things of the drawing does the software not do today? (owner, 2027-01-01, question 14517, his yes in message 14564)
- He was told the drawing holds both and approved it with them.
- A job from the card goes to any ready assistant or agent, not to Claude alone: one writing box, "Sor / İş ver", a picker of whom. The job is still a message in a channel the team reads, and a change to a record still comes for approval first.
- The card's foot shows how much of the day's Pinegrap AI allowance is left, beside who works on the site.
- Neither needs a schema change or a new permission.

Related: docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/ui/dashboard-v2-ai-card-drawing.md, docs/memory/plans/assistant-card-redraw.md, docs/memory/workflow/decisions-made-panel-13.md
