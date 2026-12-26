---
name: decisions-made-product-393
description: Decisions made, product part 393 (2026-12-26, owner): nothing waits for after the release unless he says; a flow without its owner is taken over; other models as assistants
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-392.md`.

## What may be left for after the release? (owner, 2026-12-26, to the architect)
- Owner (2026-12-26): "yayın sonrasına ben söylemeden birşey sarkıtma". Nothing is put after the release of the open version unless he says so; what had been put there became work at once.
- A piece that needs a schema change or a product decision still goes to him first, as a question with its options, not as a later list.

## Who takes over a flow whose owner is gone? (owner, 2026-12-26, agent channel poll 550)
- Before: a flow whose owner left the team, was disabled or deleted ran on no path, and nobody could publish, share or hand it on; `decisions-made-product-297.md` had "no take-over".
- Now: Manager and above (Designer, Administrator) see such a flow in the Flows list as a row that says its owner is no longer on the team, with "Take over". Whoever presses it becomes the owner; the flow arrives paused and runs again once they publish it with their own rights. The shares stay. No schema.
- Architect, with it: the shares of somebody disabled or out of the team stay everywhere, as a share is the right of whoever received it; an assistant's request reads a shared flow or table as its asker's screen does. Nothing runs, writes or is asked in a disabled account's name.

## Which models can be an assistant like Claude and Pinegrap AI? (owner, 2026-12-26, to the architect; poll 551)
- Owner (2026-12-26): "chatgpt gemini perplexity ve uygun diğer benzer modelleri de claude ve pinegrap ai seviyesine getirelim. alanlarda adı anıldığında kurulum kutusu çıksın kurulum yerine yönlendirsin."
- Before: a model assistant answered in channels and flow boxes only; the talk, the Artifact Canvas and the Studio listed Pinegrap AI and Claude by name (architect, 2026-12-14, `decisions-made-product-234.md`: "joins later").
- Poll 551: as for Claude. A model assistant's talk, canvas and Studio open on every site with the site's own key. Owner on 3D (2026-12-26): "3D benim yerel makinamda çalışıyor onu bedava yapamayız": a 3D drawing asks Pinegrap Premium whoever draws (`decisions-made-product-338.md`).
- Owner (2026-12-26), on his worry that other models are weak: "bir test yapalım yetenek testi? bir model o testten geçerse sistemimiz bu testin sonucunu bir kere kaydeder ve o asistana izini verir". A model assistant gets its talk only once it passed the test, its security jobs included (owner: "güvenlikten de geçmesi gerekir"; `plans/assistants-any-model-test.md`).
- The features that answer inside a click stay with Pinegrap AI (`decisions-made-product-127.md`). Plan: `plans/assistants-any-model.md`.

Related: docs/memory/workspace/workspace-flows-shares.md, docs/memory/workspace/model-assistants.md
