---
name: human-tester-data-tables
description: Data tables worked out with the human tester before live sites (owner, 2026-12-17): where it runs, the odd Site access part, the schema still open, her Data test held until its faults land
---

## What is worked out with her before Data tables reach live sites?
- Owner (2026-12-17, agent channel message 3295): "veri tabloları canlı sitelere dağıtılmadan tuğbaya ne işe yaradığı bilgisi verilsin ve geliştirme için birlikte yol izlensin".
- It runs in the agent channel's discussion "veri tablosu geliştirme", which follows the architect. The channel's note "Veri tabloları: ne işe yarar, canlıdan önce birlikte bakacaklarımız" says what Data is for and keeps her findings with their state.
- Owner (2026-12-17, message 3299), of the "Site access" tab's four permissions: "yetkilendirme kısmını garip buldum bizim yazılıma ait gibi gelmedi". She could not follow how they work (message 3303). The first candidate for a drawing (`drawing-is-real.md`).
- Owner (2026-12-17, message 3304): "canlıda dağıtılmadığı için db de değişiklik henüz serbest (veri tabloları için)". Until 2026.11.0 is on live sites a schema change of Data may be proposed; each is still asked of him by itself (`CLAUDE.md`, Fixed rules 5).

## Why does her Data test wait, and what does she try meanwhile?
- Owner (2026-12-17, discussion message 3317): "ya bu sürede test edeceği başka alan ver tuğba özellik olgunlaşınca test etsin". She had tried sections 1 and 2 of the Data list; both brought faults (#16110, #16121), and a table she put on a page never showed while designing (#16077).
- No Data list goes to her until the open `bug` issues of Data have landed and the test site carries them (`dev-machine-pull-refused.md`). Then the architect writes in the discussion and she tries what is left: the "Data" widget on a page, what a visitor sees, the phone.
- Meanwhile she has ready areas that fit her SEO work (message 3324): the 404 Log, redirects by short links, the "AI Crawlers" card of Site Settings › SEO with robots.txt and llms.txt, the Accessibility report. After them the calls and channel list (agent channel message 3264).
- The architect walked the Data screens on the test site first (owner, message 3316) and left the table "pg-test Satışlar" there, its "View" set to "Everyone": a ready example for her. The walk found that the "Data" widget writes figures and dates in the English form on a Turkish page (#16077).

## What is owed to her?
- Word once Data's faults have landed and the test site carries them.
- Word once a page exists on which a visitor writes a row; there is no ready form (`workspace/data-site-overview.md`).

Related: docs/memory/workflow/human-tester.md, docs/memory/workflow/dev-machine-pull-refused.md, docs/memory/workspace/data-site-overview.md
