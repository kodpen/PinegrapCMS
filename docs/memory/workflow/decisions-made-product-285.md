---
name: decisions-made-product-285
description: Decisions made, product part 285 (2026-12-22): free photo searches go through the Kodpen API's photos route; a site's own Unsplash key stays; what leaves the site with a search
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-284.md`.

## Do free photo searches go through Kodpen's API? (owner, 2026-12-22)
- Yes. A site's free photo searches ask the photos route of the Kodpen API (`api.kodpen.com/v1`), which holds the photo sources' keys. A site still types no key for photos (`decisions-made-product-254.md`).
- His words, in the session that fixed the photo search: the service is "managed in one place for all of Pinegrap" (ai.pinegrap.com or a photo service of its own; "kararı sen ver"), and a key cannot ship in the code, as the software is open source. To the architect, once the route was live: "yazılım tarafı yapılabilir sunucu tarafı yapıldı".
- Why: without a key Openverse gives one address 10 searches a day, shared by every site of a server, so a site made from a description kept its sample pictures (`designer/site-photos-search.md`).
- The route is one of the existing Kodpen API, which every site already asks for its licence and its updates; ai.pinegrap.com takes a Premium licence key and the free photos are for every site.

## Which sources, and who chooses them? (owner, 2026-12-22)
- "köprü kurduğumuzda pixabay ve unsplash ve openverse hepsinden fotoğraf çekecek şekilde ayarlarız olur mu?" and "bunlar geliştirme sürecini uzatır karma sistem yaparız kodpen arkasında": several sources stand behind the one route.
- A source is opened, ordered or closed on the server alone, never in the software: "yazılım içinde seçmek mantıklı mı bilmiyorum ama sunucu tarafı ok". The software shows each photo with the source and licence names its answer carries.
- Unsplash may so reach a site that typed no key, through the route. This replaces "offered only where a site typed its key" of part 254.
- It starts on the sources' free limits: "ilk etapta bizi idare ederler ileride sınırlara dayanırsa düşünürüz".

## What happens to an Unsplash key a site typed itself? (owner, 2026-12-22)
- Asked "Sitelerin kendi girdiği Unsplash anahtarları çalışmaya devam etsin mi, yoksa kaldırılsın mı?" he answered "Evet, kalsın".
- The key, its page of Connections and the searches made with it stay as they are. Such a site leaves the route's Unsplash photos out of its results: no photo shows twice, and its own allowance is the one used.

## What leaves the site with a search? (architect, 2026-12-22, following the decision above)
- It widens decision 16 of `platform/vendor-api-decisions.md` ("only the basic inventory goes out") for this route alone.
- Sent: the search words, whether a person or the software picks the photo, the page number; when a photo is used, its source and id; a random installation id drawn for the photo searches alone; the software's version. As with any request, the server's address reaches Kodpen.
- Never sent: the site's name or address, the licence key, a cookie, who searched, the page or canvas the photo is for, the description a site was made from.
- The id is neither the problem report's nor Send feedback's (`decisions-made-product-235.md`): a search must not tie a site's anonymous reports to what it looks for.
- Both calls are POST, so the words stand in no address and no access log.
- No switch is added: the searches already left the site for Openverse, and the route gets less than Openverse did (no browser of a person asks it).
- The privacy text on pinegrap.com has to say it; that page is the owner's (`workflow/user-docs-pages.md`).

Related: docs/memory/platform/photo-route-overview.md, docs/memory/designer/site-photos-search.md, docs/memory/platform/vendor-api-decisions.md
