---
name: decisions-made-panel-13
description: Decisions list, panel part 13 (2026-11-21 on): the dashboard's Assistant card keeps the agent chat while Claude is off, a short note when no agent is connected; its notice went in product part 500
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-panel-12.md`.

## Does the dashboard's Assistant card keep the agent chat while Claude is off? (owner, 2026-11-21, in the architect's window, with a picture of the card)
- Owner: "bu kart claude kapalıysa ajan sohbetinide kaldırıyor. aslında ikisi bir nevi farklı şeyler claude kapalı olursa tepede asistan bağlantısı yok uyarısı olsun ancak ajan ile konuşma bağlı ajan olduğu sürece açık gelsin. ayrıca ajan bağlı değilse ajan kanalı ve ajan bağlamayla ilgili kısa bilgilendirme olsun".
- So Claude and the agents are two things on the card. The chat stays for as long as an assistant other than Claude can be asked.
- The notice at the top that said Claude is off was taken back by the owner on 2027-01-01, when the card was drawn again for every assistant (`decisions-made-product-500.md`).
- With no agent connected the card says in a few lines what an agent and its channel are and where one is connected.
- What it replaces: the card drew only "Connect Claude" while Claude was not ready and hid the chat, the agent questions and the proposals with it (`ui/dashboard-v2-ai-card.md`).
- How each state is laid out as built: `ui/dashboard-v2-ai-card-claude-off.md`.

Related: docs/memory/workflow/decisions-made.md, docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/workflow/decisions-made-product-500.md
