---
name: decisions-made-product-407
description: Decisions made, product part 407 (2026-12-26): pages with forms cached before the release, the product code field is legacy, classic sites' move is the next focus, real answers of assistants
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-406.md`.

## Are pages with forms kept in the page cache before the release?
- Owner (2026-12-26): "Üç adım da yayından önce". The Add to Cart form, the site form with its CAPTCHA and a public event's `?id=` are done before 2026.11.0, each its own PR; a setting keeps today's gate. Figures and the proof: `platform/page-cache-starter-sites.md`.
- It replaces the architect's "after the release" of 2026-12-25, by the owner's rule that nothing is put after the release unless he says so.

## Is anything built on a product's code field?
- Owner (2026-12-26): "ürün kodu aslında legacy bir özellik yakında tamamen kalkmasını planlıyorum görsel tasarımcıda görseller zaten ayarlanıyor sistem widgeti üzerinde".
- So no step adds a screen, a setting or an assistant ability on a product's or a group's code field, its image loop or `config.product_image_code_template`. What a save does there stays as it is: the block saved last is the start of the next new product (`pg_pb_store_image_code_template()`).
- When the field is removed is the owner's to say; nobody plans or starts the removal before.
- A question to the owner about a part of the product says what the part is and whether a newer way replaced it: this one was first asked without that and answered the other way.

## What is the next focus after the open steps?
- Owner (2026-12-26): "legacy site sayısı yüksek elimde, onları yeni görsel tasarımcıya taşıma planı şimdilik tutmadı sitelerin tasarımlarınca ciddi bozulmalar oldu bunları onarmam çok zor, o noktaya odaklanmak daha mantıklı".
- Moving classic styles into the visual designer (`designer/legacy-overview.md`, steps LD, LG, LE, LB, all closed) was measured on the two starting sites alone. On his real sites the designs broke badly.
- First the faults are gathered from a real site, classic and moved page side by side; then a plan. No site's name and no personal data on GitHub, in memory or in the channel: the rule of each fault only.

## How is an assistant's step tried with a real provider's answer?
- Architect (2026-12-26). A worker cannot reach a real assistant: a message written with an application's key asks none (`ws_api_message_asks_assistants()`), and a sign-in would be a password in a brief.
- So an assistant PR says "not tried with a real provider" and carries a short list: what to ask, what a right answer shows. The architect walks the lists in the owner's panel session after a beta that holds the PRs and names the faults.
- A sandbox may get a licence of its own, by the owner's offer: the real key only as a network secret of the cloud environment for the gateway's host, never in a variable, a brief or a file (the environment's variables are read by every session there). Not tried yet.
