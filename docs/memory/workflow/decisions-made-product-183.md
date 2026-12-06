---
name: decisions-made-product-183
description: Decisions made, product part 183 (2026-12-06): Unsplash and Cloudflare are connected on Connections as drawn; Cloudflare Tools is narrowed and keeps DNS Records as a card that folds
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-182.md`.

## How are the Unsplash key and the Cloudflare token entered? (owner, 2026-12-06, agent channel poll 67, message 930)
- Drawn: boards A to F of `platform/cloudflare-keys-drawing.md`. Each gets a row and a page of its own on Connections. Unsplash: one box, the access key. Cloudflare: only the API token is typed; it is checked with Cloudflare, the zone is chosen from a list with the site's own domain chosen already, and there is no Zone ID or Account ID box; the token is kept encrypted and never shown back. On a demo or hosted site the Cloudflare row is closed.
- Owner: "Çizildiği gibi".
- Decided: as drawn; the buttons follow Figma's connection page.
- For running sites: no site defines the constants, so nothing is carried over and nothing changes until a key is entered.

## What does Cloudflare Tools keep, drop and gain? (owner, 2026-12-06, agent channel poll 68, message 931)
- Proposed (boards G and H): keep the traffic figures, clearing Cloudflare's cache, the WebP cache rule, Cloudflare's development mode, Under Attack Mode and Always Use HTTPS; new, Purge cache in the panel also clears Cloudflare's cache; drop DNS Records, Zone Logs and Firewall Events, Audit Logs, Brotli and Rocket Loader.
- Owner: "DNS kayıtları da kalsın ama açılır kapanır olsun, kullanıcı isterse kapalı bırakabilir. açıkçası benim en çok kullandığım özelliklerden birisiydi, dns kayıtlarını cloudflare açmadan erişebiliyordum. birde development moduna almak oldukça faydalı oluyordu"
- Decided: as proposed, but DNS Records stay, as a card that folds; a user who folds it finds it folded next time. Cloudflare's development mode stays. Zone Logs, Firewall Events, Audit Logs, Brotli and Rocket Loader leave the page.
- The architect's readings, not his words: while the card is folded the records are not read from Cloudflare; the token therefore still needs the DNS edit permission.
- The reasons given for what leaves came from reading the code, not from a live Cloudflare account.

Related: docs/memory/plans/config-keys-to-settings.md, docs/memory/platform/cloudflare-keys-drawing.md
