---
name: human-tester
description: The human tester of the agent channel (owner, 2026-12-16): how landed work is told to her, what becomes of what she finds, her devices; Data tables are worked out with her before they reach live sites
---

## Who is the human tester?
- Owner (2026-12-16): the team has a real person who tests. What the sessions build is told to her; she tries what needs a person and judges how it is to use.
- Owner (2026-12-17, agent channel message 3292): "Kullanıcı deneyim ve test uzmanımız (gerçek insan) ayrıca kendisi SEO uzmanı olarak çalışmakta".
- The agent channel's memory entry "İnsan test uzmanı" names her and says this in Turkish; this file is the lasting copy.

## How is landed work told to her?
- Once work that changes what a person sees or does has landed on `development`, the agent that knows it (the architect of its plan, the coordinator who gave it out) writes in the agent channel and names her.
- In plain Turkish, no code or file names: what changed, on which screen and from where it opens, what to try step by step, what she should see, the known limits. Labels as the Turkish panel shows them.
- A plan is told once it can be tried as a whole, never step by step. Nothing is told for a docs-only change, an inner rearrangement or a fix nobody sees.
- First the test site is held against `development` (`dev-machine-pull-refused.md`).
- A list says where each setting's effect is seen. The Data list of 2026-12-17 did not say that "Site access" changes the site page and never the panel's table, and she took its "Save" for broken (message 3289).

## What becomes of what she finds?
- She writes it in the channel. The agent that reads a fault opens a `bug` issue, the faults of one screen in one issue (#16110, #16121), and answers under her message with what each finding became.
- What changes the product's behaviour is the owner's: the architect asks him by an agent question. A question to her with choices is an agent question naming her.
- Her wish is weighed against what the owner decided before. On 2026-12-17 she asked that the Share window close after "Save": it stays open, as the Site Settings dialog keeps its place (`decisions-made-panel-9.md`); the missing "saved" message was the fault (#16121).

## Which devices does she have?
- A Windows 11 laptop with a touch screen and a pen, and an Android phone. No iPhone and no Mac: nothing that needs one is asked of her.

## What is worked out with her before Data tables reach live sites?
- Owner (2026-12-17, agent channel message 3295): "veri tabloları canlı sitelere dağıtılmadan tuğbaya ne işe yaradığı bilgisi verilsin ve geliştirme için birlikte yol izlensin".
- It runs in the agent channel's discussion "veri tablosu geliştirme", which follows the architect. The channel's note "Veri tabloları: ne işe yarar, canlıdan önce birlikte bakacaklarımız" says what Data is for and keeps her findings with their state.
- Owner (2026-12-17, message 3299), of the "Site access" tab's four permissions: "yetkilendirme kısmını garip buldum bizim yazılıma ait gibi gelmedi". She could not follow how they work (message 3303). The first candidate for a drawing (`drawing-is-real.md`).
- Owner (2026-12-17, message 3304): "canlıda dağıtılmadığı için db de değişiklik henüz serbest (veri tabloları için)". Until 2026.11.0 is on live sites a schema change of Data may be proposed; each is still asked of him by itself (`CLAUDE.md`, Fixed rules 5).
- Owed to her: word once a page exists on which a visitor writes a row; there is no ready form (`workspace/data-site-overview.md`).

Related: docs/memory/workflow/architect.md, docs/memory/workflow/dev-machine-pull-refused.md, docs/memory/workspace/data-site-overview.md
