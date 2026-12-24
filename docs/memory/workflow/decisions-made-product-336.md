---
name: decisions-made-product-336
description: Decisions made, product part 336 (2026-12-24): the owner on 3D drawings for the Artifact Canvas: a recipe out, a picture back, no drawing code inside, no words in a drawing, turning by a switch
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before is part 335, on notes pinned on the canvas for the assistant.

## Does the Artifact Canvas get pictures with the look of a 3D render? (owner, 2026-12-24)
- Asked by the owner over a cover with a 3D scene: can the canvas make such a picture, and can it be changed later?
- Yes, for every site, not for one: "sadece kodpen.com için düşünme pinegrapcms artifact canvas için düşünüyorum".
- It is drawn at that moment, by whichever assistant the person works with: "o anda pinegrap ai ve ya bağlı asistanın da çizebilmesi". A way that works only in a person's own browser was not chosen for that reason.
- This changes `decisions-made-product-251.md` ("AI picture generation: it needs a paid outside service") for 3D drawings alone: no picture model is asked and no key is needed; a scene written as data is drawn by a service of Kodpen.

## What of it is inside the software?
- Owner: "pinegrapcms içinde kod olmayacak, sadece tariften çizim alan asistan olur". The software sends a recipe and gets a picture; no 3D engine, no drawing program and no code of one is shipped, so its licence stays as it is.
- The architect's reading, not his words: the software calls the Kodpen API alone, never the drawing service; the address, not the software, checks a recipe, so a new thing needs no release.

## Do words stand inside a drawing? (owner, 2026-12-24)
- No: "çizimlerde yazı olmamalı. fiyat başlık vs." A drawing is a ground or an object; its words are the canvas's text layers, which the site's translation reaches.
- A face that will carry words stays plain: "yazı konması beklenen alanlara metin yer tutucuları koyulmasa daha iyi olur" (a price tag on which a price will be laid). Lines that stand for words are fine where no words will ever come, such as a phone's screen beside the product.
- The plan's reading, told to him: a sign that means the same in every language (?, %, ₺) may stand by itself; a person's own logo is a picture layer laid on the thing.

## Is every drawing made to turn? (owner, 2026-12-24)
- No: "3d sitemek için ayrı anahtar olur, tek istekte hepsini aynı anda istemek yerine normal arkaplana veya bir forn isteyen 3d döndürmeye ihtiyaç duymaz". A switch of its own on the drawing, off until somebody asks.
- He wants the object inside the canvas too: "hatta artifact canvas içinde 3d objede üretip koyabilirsek güzel bir tasarım motoruna döner".
- The plan's reading: the object turns by pictures drawn from all sides, not by a 3D engine on the page; the 3D file (GLB) is a download.

## Is the model behind Pinegrap AI good enough for it? (owner, 2026-12-24)
- He asked for a trial, "her birisi 1 görsel üretsin ki kapasitesini gerçek ölçelim", and saw every result as it came, the weak ones too (`plans/canvas-3d-drawings-assistant.md`). His answer: "gayet yeterli".
- The plan's reading: 3D drawings need no stronger model, and the list of ready things stays as it is for now.

## Who may draw, and how much?
- Which licence has 3D drawings and how many a day is set at Kodpen, never in the software; the software shows the numbers and what is left.
- A site without it sees no trace of the feature but the row on Connections.

## Not decided here
- Sound for these drawings: left for later by the owner.
- A site's own drawing service in place of Kodpen's: named in the plan as a later step.

Related: docs/memory/plans/canvas-3d-drawings.md, docs/memory/workflow/decisions-made-product-251.md, docs/memory/ui/image-editor-content-sources.md
