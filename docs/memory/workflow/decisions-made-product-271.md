---
name: decisions-made-product-271
description: Decisions made, product part 271 (2026-12-21): an assistant sees the screen by the person's own switch; its gaps are found by us; it drafts a blog post where the site keeps posts
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## How does an assistant see the screen a person is on? (owner, 2026-12-21, agent channel poll 335, message 4754)
- Before: an assistant is told the screen's name, the open record and a list's filters, never what the screen shows or an unsaved value (`workspace/assistant-screen-block.md`).
- Owner (message 4753): "hedeflere ekranımı canlı olarak izle gibi bir araç bile olması (claude tarayıcı eklentisinin yaptığı gibi ama sitenin direkt kendi içinden.)"
- Offered: by the person's leave as text; by their leave as text and as a picture; always on as text. Owner: "İzin verince, görüntü olarak da".
- So: the Assistant has a switch the person turns on, "Watch my screen". While it is on the assistant is given what the screen shows, as text and, where the person also shares it, as a picture. Off, nothing more than today is told.
- Bound in every form: a password and a field or screen marked secret never go, in text or in a picture. The switch is off until the person turns it on, and the screen shows that it is on.
- Not chosen: always on without a switch.

## Who finds what the assistant lacks? (owner, 2026-12-21, agent channel message 4753)
- Owner, after a drafted flow's card that could not be opened (#17206): "eksiklikleri tek tek söylemek istemiyorum aslında eksikler tespit edilip eklensin istiyorum."
- So: the gaps are counted and closed by the plan, not reported one by one by him: the census of what an answer leaves unfinished and the wider trial, steps PP9 and PP8 of `plans/pinegrap-ai-claude-parity.md`.

## Does Pinegrap AI put a blog post on the site? (owner, 2026-12-21, agent channel message 4756)
- Owner, with a picture of an article Pinegrap AI wrote as a document: "mesela bir blog makalesi hem yeni sayfa türlerinde hemde legacy method ile ekleyebilmesi gerekir. sınırlar eksi tip te blog makaleleri her zaman form olarak. yeni sayfa stüdyosunda form, koleksiyon veya sayfa olarak makale paylaşılabiliyor bunu tespit edip eski gönderilerin içeriklerini görüp ona göre gönderi paylaşabilmeli"
- So: Pinegrap AI finds where the site keeps its posts (a form on a site of the older kind; a form, a collection or a page on a site made in the Page Design Studio), reads the earlier posts and writes the new one in their shape. Steps PP13-PP14 of `plans/pinegrap-ai-claude-parity-steps-4.md`.
- Architect (2026-12-21): the post is written as a draft and publishing asks, by the writing rule of `decisions-made-product-234.md`.

## What is the architect's, not his?
- Architect (2026-12-21): what the text holds and leaves out, its size, how a picture is taken and how the assistant looks again while it works: steps PP10-PP12 of `plans/pinegrap-ai-claude-parity-steps-3.md`.

## Is it built?
- As text: "Watch my screen" in the panel's Assistant (`workspace/assistant-screen-view.md`). Not yet as a picture, nor looking again while it works.

Related: docs/memory/plans/pinegrap-ai-claude-parity.md, docs/memory/plans/pinegrap-ai-claude-parity-steps-3.md, docs/memory/plans/pinegrap-ai-claude-parity-steps-4.md, docs/memory/workspace/assistant-screen-block.md
