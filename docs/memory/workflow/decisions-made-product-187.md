---
name: decisions-made-product-187
description: Decisions made, product part 187 (2026-12-08): add-ons, three decisions of an unfinished discussion: the PHP add-on line comes first and AI writes it; by folder and from the panel; a Manager enables, disables and removes only
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-186.md`.

## Where does what AI makes for a customer run? (owner, 2026-12-08, agent channel poll of message 1037, answered in message 1050)
- Asked: PHP included in a site cannot be restricted and no sandbox can be set up on a customer's server; the one limit that can be enforced is the Site API. Should what AI writes be a PHP add-on or stay behind the API?
- Owner, in his own words: he is the first user. His customers' sites carry changes in core files (an order's invoice as a structured Excel file, the orders list printed with pair counts for shoes, a "pairs sold this month" figure), up to seven files, `backend.min.js` among them; at every update he puts them back by hand, and a forgotten Excel button had a customer call him. From 2027 he writes no code for these. "risklerin farkındayım ama riskleri minimize edecek bir yol bulana kadar eklenti paketi konusunda geliştirme devam edecek".
- Decided: the PHP add-on line comes first, and its code is written by AI. The first thing asked of add-ons: a site's own changes survive an update.

## Through which door does an add-on written by AI enter a site? (owner, 2026-12-08, agent channel poll of message 1059)
- Decided: by file and from the panel, both in the first version: the folder put on the server by hand, and a "New add-on" screen in the panel with the code editor and Pinegrap AI.

## What may a Manager do with add-ons? (owner, 2026-12-08, agent channel poll of message 1069)
- Owner (message 1065): the Designer already reaches PHP and stands close to the Administrator; a Manager could only set up and remove add-ons.
- Asked, since uploading a package is the same power as writing code and would lift a Manager to the Designer above it.
- Decided: a Manager enables, disables and removes an add-on that is on the server; it writes no code and uploads no package (zip). Writing code stays with Administrator and Designer.

## Is the discussion over?
- No. Owner (message 1104): "şu ana kadar ki kısmı bir tur planlara ekle ama karar almaya devam edilecek ve lansman sonrasına kaldığını belirtelim, sonraki mimarlar karıştırmasın". What is open and what the architect read into the plan: `plans/addon-hook-system-ai-line.md`.
- For running sites: nothing changes; no step of this starts before 2026.11.0 has shipped (`decisions-made-product-133.md`).

Related: docs/memory/plans/addon-hook-system-ai-line.md, docs/memory/plans/addon-hook-system.md, docs/memory/plans/addon-hook-system-steps.md
