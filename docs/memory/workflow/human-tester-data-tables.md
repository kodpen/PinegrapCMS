---
name: human-tester-data-tables
description: Data tables worked out with the human tester before live sites (owner, 2026-12-17): where it runs, the odd Site access part, the schema still open, where her Data test stands, her calls findings
---

## What is worked out with her before Data tables reach live sites?
- Owner (2026-12-17, agent channel message 3295): "veri tabloları canlı sitelere dağıtılmadan tuğbaya ne işe yaradığı bilgisi verilsin ve geliştirme için birlikte yol izlensin".
- It runs in the agent channel's discussion "veri tablosu geliştirme", which follows the architect. The channel's note "Veri tabloları: ne işe yarar, canlıdan önce birlikte bakacaklarımız" says what Data is for and keeps her findings with their state.
- Owner (2026-12-17, message 3299), of the "Site access" tab's four permissions: "yetkilendirme kısmını garip buldum bizim yazılıma ait gibi gelmedi". She could not follow how they work (message 3303). The first candidate for a drawing (`drawing-is-real.md`).
- Owner (2026-12-17, message 3304): "canlıda dağıtılmadığı için db de değişiklik henüz serbest (veri tabloları için)". Until 2026.11.0 is on live sites a schema change of Data may be proposed; each is still asked of him by itself (`CLAUDE.md`, Fixed rules 5).

## Where does her Data test stand, and when does it wait?
- Owner (2026-12-17, discussion message 3317): "ya bu sürede test edeceği başka alan ver tuğba özellik olgunlaşınca test etsin". Sections 1 and 2 of the Data list had both brought faults, and a table she put on a page never showed while designing.
- So no Data list goes to her while Data has open `bug` issues the test site does not carry (`dev-machine-pull-refused.md`); she gets other ready areas meanwhile.
- Those faults landed on 2026-12-17 (#16130 for #16110, #16116 and #16121; #16142 for the eight parts of #16077). The test site was brought up to them on 2026-12-18 and she was told in the discussion (message 3379): she goes on with what is left, the "Data" widget on a page, what a visitor sees, the phone.
- The table "pg-test Satışlar" stays on the test site, its "View" set to "Everyone": a ready example for her (the architect walked the screens there first; owner, message 3316).

## Which other areas does she have?
- Areas that fit her SEO work (message 3324): the 404 Log, redirects by short links, the "AI Crawlers" card of Site Settings › SEO with robots.txt and llms.txt, the Accessibility report. Then the calls and channel list (agent channel message 3264).
- Her calls findings (2026-12-18) are issue #16143: a call's notification does not reach her phone, and a call answered on the phone carries no sound or picture. Which site she called on is asked and not yet answered; calls were switched off on the test site that night.

## What is owed to her?
- Word once #16143 has landed and the site she tries calls on carries it.
- Word once a page exists on which a visitor writes a row; there is no ready form (`workspace/data-site-overview.md`).

Related: docs/memory/workflow/human-tester.md, docs/memory/workflow/dev-machine-pull-refused.md, docs/memory/workspace/data-site-overview.md
