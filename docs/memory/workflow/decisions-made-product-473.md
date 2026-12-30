---
name: decisions-made-product-473
description: Decisions made, product part 473 (2026-12-30): the gateway's reading tool opens documentation pages alone; no ceiling on the Site keeper's articles a day; the silence mail ships untried
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-472.md`.

## Which pages does the gateway's own reading tool open? (owner, 2026-12-30, poll 657)
- Owner (2026-12-30): "Yalnız belge sayfaları". The reading tool the gateway adds to chat calls that carry tools opens the vendor's documentation pages alone: no other page and no subdomain of the vendor's site.
- Asked because that tool is added to the Site keeper's calls too and the site neither sees nor checks what it reads: what it may open is kept to pages the vendor writes itself. Given to the platform's side through the owner the same day.
- The site's own rule beside it: `workspace/pinegrap-ai-gateway-search.md`.

## How many articles may the Site keeper publish by itself in a day? (owner, 2026-12-30, poll 660)
- Owner (2026-12-30): "Tavan kalksın, 1 ile başlasın". The software sets no ceiling: the person writes the number they want at the step "Permission". It starts at 1 and stays 1 until the person changes it, so a duty that goes wrong costs one article.
- Before: it started at 1 and the person could raise it to 20 at most (`WS_KEEPER_PUBLISH_DAY_MAX`, an architect's ruling of 2026-12-28, `workspace/site-keeper-publish.md`). The ceiling goes without a schema change.
- Not tried when decided: a duty that really publishes several articles in one day. It is tried on the development site once the change is there (`workspace/site-keeper-after-web-count.md`).

## Is the licence service's mail for a silent site tried live before it ships? (owner, 2026-12-30)
- Owner (2026-12-30): "bunu denemeyi atlamayı öneriyorum zamanla zaten burada sorun varsa düzeltiriz". No trial: the switch "A mail when the site is silent" ships on 2027-01-01 with the service's side live and checked by its own side alone (`workspace/site-keeper-heartbeat-service.md`). A fault that shows is mended then.
- The trial would have stopped `job.php` on the development site for a little over six hours.

Related: docs/memory/workspace/pinegrap-ai-gateway-search.md, docs/memory/workspace/site-keeper-publish.md, docs/memory/workspace/site-keeper-heartbeat-service.md
