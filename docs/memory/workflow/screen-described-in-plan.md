---
name: screen-described-in-plan
description: No step sends a picture of its screen for approval (owner 2026-11-19) or waits for a drawing; a plan describes each screen in words, its parts from Design examples (owner 2026-11-20)
---

## Does a step send a picture of its screen for approval?
- No. Owner (2026-11-19, agent channel message 9531): "ekran görüntüsü onaylarıyla fazladan token yakmaya gerek yok mimara sorunuz olursa kanaldan sorulabilir." Why: the architect's session had read 409 pictures in a week, each on a context of 200,000 tokens (`quota-use-measured.md`).
- A worker labels its step `ready` with no picture sent to anybody; its own look is `screen-step-opens-screen.md`. A plan line that still asks for a picture is not followed; a question goes to the architect (`architect-asking.md`).
- A picture is shown only when the owner himself asks to see a screen before it lands, or in a poll whose question words cannot carry (`owner-question-picture.md`). Who looks at a landed screen: `architect-looks-at-landed-screen.md`.

## What did the owner say on 2026-11-20?
- Owner (2026-11-20, in the architect's window, with a picture of a mailbox's drawer in Site Settings › Mailboxes): "yeni tasarlanan sayfaların ayarların çok karışık anlaşılmaz ve modernizasyon kurallarımız dikkate alınmadan yapılmış olması ... yarın bir ajana tekrar tarif edip bunların hepsini baştan tasarlatınca 2x token harcamış olacağız", and "her yeni oturumda sözlerim sürekli atlanıyor".
- What he met: the drawer as one long form with paragraphs of help and no way to remove the mailbox (#10825).
- The architect first made a drawing the owner approves a condition of every screen step (message 10947). Owner, the same hour: "çizim onayı için ekran görüntülerini sana atması olayını denedik bedeli ağır oldu. hem proje durma noktasına geldi hemde mimar kotası şişti. bunun yerine planlarda tarifler daha iyi yapılsın". The condition was taken back (message 10954).

## What is the rule?
- No step waits for a drawing, but a designer plan's screen step for its sheet's merge (`decisions-made-product-106.md`). The class counts of `ui/look-new-parts.md` and `tools/check_look.php` stay; the drawings the owner did say yes to (`decisions-made-panel-12.md`) stay the model of their screens.
- How a screen is put together is written in its plan, in words, by `ui/screen-composition-rules.md`: which screen, its parts in order, the fields' groups and tabs, the states and their words, the buttons with their ranks, what removes the thing.
- The plan's author writes it with the plan. A screen step whose description has not come does not wait: the worker keeps the composition rules and writes how it laid the screen out in ten lines of the PR body.

## Where do a screen's parts come from? (owner, 2026-11-20)
- Owner: "tasarım bileşenleri oradan alınacağı planlarda yazılı olursa sorun çözülür. eğer bu sayfada olmayan bir bileşen için talep varsa o zaman mimara bileşen için tasarım örneği kaydı açılsın. mimar hem ajana hemde design examples a o bileşeni koyar biter".
- From the Design examples screen (`design_examples.php`): a plan's screen description names, for each part, the section it is copied from.
- A part the screen needs and the Design examples screen lacks: the session asks the architect in the agent channel for one (the screen, what the part must do, its states) and builds nothing of its own. The architect answers with the part (its name, markup from the look's recipes, its states); it joins the Design examples screen in the asking step's PR.
- Its patterns, and which composition rule each draws: `ui/look-design-examples-patterns.md`.

## What does the step's PR carry?
- The description it followed; where it left it, why.
- A pattern the step builds for the first time joins the Design examples screen in the same PR (`ui/look-design-examples.md`).

Related: docs/memory/workflow/screen-follows-drawing.md, docs/memory/ui/screen-composition-rules.md
