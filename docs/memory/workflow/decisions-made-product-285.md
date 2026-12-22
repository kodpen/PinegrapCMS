---
name: decisions-made-product-285
description: Decisions made, product part 285 (2026-12-22, owner): free photos are searched through the Kodpen API, no key ships in the software or is asked of a site; a site's own Unsplash key stays
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-284.md`.

## Where are free photos searched? (owner, 2026-12-22, in the photo search session)
- Through one address of the Kodpen API, for the whole software: "ai.pinegrap.com üzerinden olur veya fotograf işini yapan bir mikroservis gibi api.kodpen.om/image gibi bir yol mu yapsak tüm pinegrap içinde de oradan yönetilir kararı sen ver". Chosen: `api.kodpen.com/v1/photos`, as every site asks that API already and needs no licence key for it.
- Why: Openverse gives a caller without a key ten searches a day for one IP address (`designer/site-photos-search.md`), and a key cannot ship: "yazılım açık kaynak oldugu için anahtar uygun değil".
- Where a photo comes from is no setting of the software: "yazılım içinde seçmek mantıklı mı bilmiyorum ama sunucu tarafı ok". Each photo of an answer names its own source.
- What stands behind the address is the vendor's and is not written here (`decisions-made-product-220.md`).
- "No key is asked of a site for photos" (`decisions-made-product-254.md`) stays.

## What happens to an Unsplash key a site typed itself? (owner, 2026-12-22)
- It stays and goes on working. Asked "Sitelerin kendi girdiği Unsplash anahtarları çalışmaya devam etsin mi, yoksa kaldırılsın mı?" the answer was "Evet, kalsın": the site uses its own allowance and its setup is not broken.
- "Offered only where a site typed its key" of `decisions-made-product-254.md` holds for the site's own search of Unsplash alone; an answer of the address above may name Unsplash as a photo's source too.

Related: docs/memory/designer/site-photos-search.md, docs/memory/platform/unsplash-access-key.md, docs/memory/platform/vendor-api-decisions.md
