---
name: decisions-made-product-127
description: Decisions made, product part 127 (2026-11-29): the AI features that answer inside a click stay Pinegrap AI's, a site chooses no other assistant for them (poll 277, after poll 275 was taken back)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-126.md`.

## May a site give its AI features to another assistant? (owner, 2026-11-29, agent channel poll 277, message 16056)
- What he had asked (message 15991): "pinegrap ai özellikleri ayrıca claude ve diğer ajanlar ile değiştirme imkanı da önemli örneğin sayfa oluştururken tariften site tasarlama için pinegrap ai testlerimde başarısız oldu … asistan için kullanıcıya geniş bir kapı bırakmış olalım."
- The architect planned a row "AI features" in Site Settings (plan `assistant-choice`) and asked in poll 275 whether a site without Premium may use it. He chose "Yalnızca Premium'da", then took it back.
- Owner (message 16054): "seçimi yanlışlıkla yaptım. pinegrap AI kalsın, gerekirse premium lisans satmak için yol olarak kullanırız yazılımın bu kısmı kalsın". Owner (message 16055): "gerekirse Pinegrap AI arkaplanda başka yapay zeka ajanları kullanır ve premium lisans alan kullanıcılar bize ödeme yapar gelir kapısı olur".
- Asked again with three choices (poll 277), the architect recommending the choice on a Premium site. Owner: "Seçim hiç olmasın".
- Decided: the features that answer inside a click (a site from a description, Write with AI, translation, the e-mail suggestion, the Workspace drafts, the flows' AI) run with Pinegrap AI only. No setting gives them to a model assistant, on any licence. Poll 275's answer is not a decision.
- Not chosen: "Seçim Premium'da açılsın", "Her sitede açılsın".
- Why, in his words above: Pinegrap AI is the way a Premium licence is sold; a better answer comes from the service using other AI services behind it.
- What follows: plan `assistant-choice` stopped, its files deleted, the PR of its first step (#12545) closed unmerged. The one thing kept, as the chosen option said: a cut answer is told and the plan of pages gets its room, issue #12546.
- Not touched: a model assistant in a channel, a note or a task, on every site (his word of 2026-10-27, `decisions-made-workspace.md`); the person's browser model of Write with AI.
- A later proposal to let a feature ask another assistant meets this entry first. The calls it covers: `workspace/ai-features-pinegrap-ai.md`.
- Running sites: nothing changes.

Related: docs/memory/workflow/decisions-made-product-126.md, docs/memory/workspace/ai-features-pinegrap-ai.md, docs/memory/workspace/model-assistants.md
