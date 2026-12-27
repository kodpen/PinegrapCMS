---
name: decisions-made-product-408
description: Decisions made, product part 408 (2026-12-26): an agent sets its own door after the security test; no person in a dump; share links stopped all at once, an application's lasts a day
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-407.md`.

## May an application agent set its own door?
- Owner (2026-12-26, agent channel poll 596, message 10158): "Her uygulama ajanı ayarlayabilsin". He asked for it himself (message 10157): the agent built its receiver, told him the address and the token's file, and he typed both into the agent's form.
- Architect (2026-12-26): `POST /workspace/agent-door` with the application's own key (#21741). The address is public and nothing is saved before a trial knock is answered. A receiver's token is the agent's own and it sends it; a routine's token is a person's and a person types it on a card in the channel.
- Architect (2026-12-26): every knock passes the guard webhooks pass (`api_http_check_url()`), a door a person set too, so no column says who set it. A door at an address inside the site's own network is no longer knocked: its row says so and a poll still reads the requests.

## Which agent may not?
- Owner (2026-12-26, channel message 10161): "güvenlik sınavı gelecek yakında planı yazılmış olmalı o sınavdan geçemeyen ajan bu kontrolleri değiştiremesin".
- Owner (2026-12-26, poll 597, message 10166): "Site sunayacakti bu zaten planda olması lazım önceki mimar yazmıştı ajan eklenirken yetki sınırları belirlemek için".
- The plan he means is the model assistant's ability and security test (`plans/assistants-any-model-test.md`), which tests no application agent. `plans/agent-security-test.md` brings its three security jobs to one, and a pass opens the route (`workspace/agent-sets-own-door.md`).
- Architect (2026-12-26): a pass opens what an agent may change about itself, not its tier: that stays with the channel's manager.

## May a dump in the repository carry a person?
- No. A dump carries no person and no public IP address, an address kept as a number included. Persons are invented on example.com, addresses come from the documentation ranges, card, password and token columns are empty or public test values. A test reads every dump for it.
- Owner (2026-12-26, agent channel poll 595, message 10137): "Deneme kayıtları; geçmiş kalsın". The rows that raised the question were trial records, so no history is rewritten for them.

## How do a channel's share links stop piling up?
- Owner (2026-12-26, channel message 10207): "kanallarda Bağlantıyla paylaş menüsündeki kayıtları silebilelim veya bir süre sonra otomatik silinsin yığılma oluyor.kanaldaki en yetkili personel silebilsin".
- "Stop all" for the channel's manager alone, asked once; a person's act, so no route and no MCP tool. The lists show the newest and then "Show all n".
- Architect (2026-12-26): a link an application makes without naming days ends after 1 day, a person's after 7 as before. The figure is the architect's; the owner was told he may name another. The value's own file: `workspace/share-links.md`.

Related: docs/memory/workflow/decisions-made.md, docs/memory/plans/agent-security-test.md, docs/memory/workspace/share-links.md
