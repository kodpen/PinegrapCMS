---
name: decisions-made-product-181
description: Decisions made, product part 181 (2026-12-06): Unsplash and Cloudflare keys become database settings; the answers to #13096, #13097, #13488 and #13820
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-180.md`.

## Do the Unsplash and Cloudflare keys stay constants of config.php? (owner, 2026-12-06, in the architect's window, agent channel message 918)
- His plan: what only `data/config.php` holds moves into Settings, these two keys first; database credentials, `ENCRYPTION_KEY` and the like stay in the file.
- Owner: "usplash ve cloudflare şu anda hiçbir sitede kullanılmıyor yani define devredışı bırakılıp direkt db de bir ayar bile olur. ve cloudflare sayfası, şu anda stabil çalışmıyor. gerekirse özelliklerini de pinegrapa göre genişletir veya daraltırız."
- Decided: the Unsplash access key and the Cloudflare token and zone are settings kept in the database. `UNSPLASH_ACCESS_KEY`, `CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ZONE_ID` and `CLOUDFLARE_ACCOUNT_ID` are no longer read; no value is carried over, as no site defines them.
- Open until he answers the drawing: what Cloudflare Tools keeps, drops and gains.

## A TikTok Shop package whose id changes after import? (architect, 2026-12-06, agent channel message 920, #13096)
- The pull emits each earlier package of the order that the order detail no longer lists as CANCELLED, as Trendyol's split does; the stock goes back before the new package takes it. No key format change, no schema.
- Known gap: two orders combined into one package.

## A cancel of a line sold while its product tracked no stock? (architect, 2026-12-06, agent channel message 920, #13097)
- Such a line records `stock_taken` 0 at the sale, so a cancel or a restore moves nothing for it. NULL means only a row from before the column. Readers that show "short" check the product's tracking. Rows already stored stay as they are. No schema.

## A template with shop pages opened on a site whose shop is off? (architect, 2026-12-06, agent channel message 920, #13488)
- It follows `decisions-made-product-154.md`: a page's requirement counts as met when the template's own features will switch it on and the user may run the set-up (role 0 to 2). The shop pages open; Publish switches the shop on. A role 3 user gets the template without them.

## The Activity tab of a channel with two linked repositories? (architect, 2026-12-06, agent channel message 920, #13820)
- No line format change and no column: with more than one repository link the block names every linked repository, says the counts cover all of them and links no label line to a pull request. A line's repository comes with the tracking plan's card (`decisions-made-product-128.md`).

Related: docs/memory/workflow/decisions-made-product-180.md, docs/memory/workflow/decisions-made-product-154.md, docs/memory/workflow/decisions-made-schema-33.md
