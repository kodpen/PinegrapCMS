---
name: decisions-made-product-388
description: Decisions made, product part 388 (2026-12-26, owner): an assistant's row in the Workspace opens the Assistant column, its talk in the centre goes; dozens of ready flow setups and templates
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-387.md`.

## Where does a talk with an assistant open in the Workspace? (owner, 2026-12-26, to the architect)
- Before (`decisions-made-product-233.md`, 2026-12-14): the talk is a row of the Workspace's list and is drawn in the centre; the Workspace screen has no Assistant column.
- Owner (2026-12-26): "Asistana sor sohbet alanı daraltılmış hoş durmuyor, ekran ortasında scrollbar filan kalıyor ve yetenek açısından sıkıntılı. kararım şöyle: direkt mesaj altında asistanların adı korunsun. ancak sohbet penceresi oradan kalksın, tıklandığında claude veya pinegrap ai hangisi tıklanmışsa onun paneli sağdan açılsın asistana sor olarak."
- For channels: "kanallarda da asistana sor sağdan açılabilsin"; if the right panel makes trouble there, the click goes to Today (`workspace.php?view=home`) and the panel opens there.
- His finding with it, a fault: over a channel the Flows card "Describe it to the assistant" went to the talk in the centre, while on the Flows screen it opens the column.
- Rule: of part 233 the row in the list stays; the talk in the centre goes. In the Workspace an assistant is asked in the panel's Assistant column, on the assistant whose row was clicked, from every road that led to the talk.
- Architect: the centre's talk is taken out, not kept beside the column; a channel's own assistant, which answers in the channel, is untouched. The screen in words and the step: `plans/workspace-assistant-column.md`.
- Read in the code, not tried: nothing in the column needs the screen to be another than the Workspace; what has to be tried is its width beside the Workspace's own right panels.

## What ready flows does the site offer? (owner, 2026-12-26, to the architect)
- Owner (2026-12-26): "hızlı kuruluma yeni düzinelerce hazır seçenekler gelsin bunlar blog makalesi yazdır, asistana günlük görev ver asistana ek olarak başka değeri yüksek seçenekler de olsun. şablon alanına ise değerli hazır akış şabonları ekleyelim ve bu şablonların en az 5 tane karmaşık işleri çözen (kompleks yapıda da olur) akış şablonu olsun."
- Before: nine recipes in the quick setup, none with an assistant; some forty templates.
- Rule: the quick setup offers dozens of ready setups, among them a post written and a daily job for the assistant; the gallery gets valuable templates, at least five of them complex.
- Architect: thirty-eight recipes and fifteen templates, seven complex, by `plans/flow-ready-setups.md`; what an assistant writes starts at "Proposes" and a post as a draft; no recipe names a country's provider; no schema.

Related: docs/memory/plans/workspace-assistant-column.md, docs/memory/plans/flow-ready-setups.md, docs/memory/workspace/assistant-talk-workspace-screen.md, docs/memory/workflow/decisions-made-product-233.md
