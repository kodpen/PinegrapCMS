---
name: product-photos-renewed-hunt
description: Bug hunt (2026-12-24) of a shop that renews all its product photos: 120 uploads, products and variants, order and cover, crop, replace, old ones to the bin and back; where each picture shows
module: product_parts, product_feeds
---

## Which situation was followed?
- A shop with about forty products, some with variants, renews every photo. The new files are large, turned by a phone's rotation mark, see-through PNG, named with spaces, Turkish letters and capitals, two of them broken.
- They are uploaded in one go, put on products and variants (Pictures card, drag, the import file's `image_name` column), put in another order, cropped, replaced under the same name; the old ones go to the Recycle Bin and one comes back.
- Then every place a product's picture shows is opened: lists, product page, cart, order, mail and receipt, share card, feeds, marketplace queue, packing list, the panel's lists and search.

Related: docs/memory/commerce/product-own-picture.md, docs/memory/ui/picture-tiles-card.md, docs/memory/commerce/product-file-every-week-hunt.md, docs/memory/commerce/product-variants-hunt.md
