---
name: decisions-made-product-389
description: Decisions made, product part 389 (2026-12-26, owner, to the architect): an assistant asked about something on the screen offers "Watch my screen", also as a picture, and looks before it answers
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-388.md`.

## May an assistant ask to see the screen? (owner, 2026-12-26, to the architect)
- Before (`decisions-made-product-271.md`): the person turns "Watch my screen" on; while it is off the assistant is told not to ask for it (`workspace/assistant-screen-look.md`).
- Found by the tester: on Create Product she asked Pinegrap AI what the switch "Enable Product Form" is for, and it could not say.
- Owner (2026-12-26): "pinegrap gerek görürse ekranımı izle ve veya resim olarak da izle seçeneklerini kullanıcıya sorsun kullanıcının niyeti ekrandaki bir alan hakkındaysa. kullanıcı onay verirse yanıt vermeye başlamadan önce ekranı incelesin, kullanıcı reddederse yinede yardımcı olmaya çalışır".
- Rule: when the person's question is about something on the screen and the switch is off, the assistant asks, with the choices "Watch my screen", "Also as a picture" and no. On a yes it looks at the screen before it answers; on a no it still helps as well as it can.
- What stays of part 271: the switch is turned on only by the person's own press, which the answer to that question is; the screen shows that it is on; a password and a field or screen marked secret never go, in text or in a picture.
- Architect: asked in the talk as a question with those choices, in the look an assistant's question already has there (no new card); once in a conversation, and a no is not asked again in it; for Pinegrap AI and Claude alike; only in the person's own talk on a panel or Workspace screen, never in a flow's job, a note or a task, where nobody sits at a screen.
- Architect: a row without a help line stays unexplained with the screen in view too, so the rows of Create and Edit Product without one get one (a task of its own).

Related: docs/memory/workflow/decisions-made-product-271.md, docs/memory/workspace/assistant-screen-look.md, docs/memory/workspace/assistant-screen-picture.md
