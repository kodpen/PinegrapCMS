---
name: decisions-made-product-310
description: Decisions made, product part 310 (2026-12-23): a flow's box writes a post as a draft, and publishes it at once when its switch is on
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-309.md`.

## How does a post written by a flow reach the site? (owner, 2026-12-23, agent channel poll 389, message 5969)
- Owner (2026-12-23): "otomasyona ağırlık veriyoruz o yüzden kutuda varsayılan taslak olarak desin ama anahtar açarsak direkt yayınlansın".
- Not chosen: a draft that goes live when a person approves a card in a channel; a draft only, published from the post's own screen.
- Why asked: a flow drafted by "Describe it to AI" from "write a blog article, publish it and tell the General channel" posted the whole article into the channel. No box of a flow put a post on the site: Pinegrap AI's post tools served only a request a person asked (`workspace/workspace-ai-post-tools.md`).
- So: a flow gets a box that writes a post where the site keeps its posts. It saves a draft; with the box's switch on, the post is live at once, read by nobody first.
- It widens `decisions-made-product-234.md` (a post asks every time) for this box only: the switch is the leave, given once by the person who sets the box.
- Architect: the switch is off on a new box and on every box "Describe it to AI" or an assistant draws; only a person turns it on, and only one who may publish in that place. A run checks the starter's right again, as the change box does.
- Architect: the box asks Pinegrap AI, which reads the newest posts of the place first and writes in their shape, as in a talk (`decisions-made-product-271.md`). It hands the title and the post's link on, so the channel is told with a link.
- The steps: `plans/flow-writes-post.md`. The faults the same flow showed: issues #18758, #18759, #18760.
