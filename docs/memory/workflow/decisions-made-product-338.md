---
name: decisions-made-product-338
description: Decisions made, product part 338 (2026-12-24): the owner on the 3D drawings plan: names of things by language, a Pinegrap Premium licence for both assistants, long drawings not waited for
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-337.md`.
- Built: `platform/drawing-3d-overview.md`; what these answers changed in the plan: `platform/drawing-3d-settled.md`.

## What did the owner answer on the plan for 3D drawings? (owner, 2026-12-24, to the architect)
- Asked by the architect after reading the plan, five points; the owner's first decisions on 3D drawings are in `decisions-made-product-336.md`.
- Names of the ready things by language code, the panel showing its own language with English as the fallback, and not Turkish and English alone: "evet". The software is for every country; the panel has five languages.
- A drawing that takes half a minute or more (a turning object, a loop) is not waited for inside a request; the browser asks again every few seconds: "senin kararın kabul".
- Who may use it: "claude kullanan bu özellikten faydalanmak için pinegrap premium sahibi olmalı, pinegrap ai zaten lisanssız kullanılamaz. lisans tarafı senin kararın ok". So 3D drawing belongs to a Pinegrap Premium licence, whichever assistant draws.
- The two largest steps cut in two each: "önerin ok".

## What follows for the licence? (architect, 2026-12-24)
- The licence's state is asked once a day and when the 3D mode or the Connections page opens, not hourly.
- A site whose licence has no 3D shows the row on Connections with "This site's licence does not include 3D drawings." and nothing else: no tool, mode or route.
- An API key gets a share of the licence's day, half without a setting, so a script cannot use up what the people in the panel draw with.

Related: docs/memory/workflow/decisions-made-product-336.md, docs/memory/platform/drawing-3d-overview.md
