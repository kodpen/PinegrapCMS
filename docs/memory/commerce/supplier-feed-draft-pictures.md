---
name: supplier-feed-draft-pictures
description: Pictures of a supplier feed's drafts: how large one may be (64 MB, not PHP's upload limit), what is asked of disk and memory, where a refused one is told, whether a later pull fetches it
module: supplier_feed_drafts
---

## Which pictures does a draft get?
- The mapped picture field and its repeats (`key[2]`…), a value split before each address, 10 at most (`pg_supplier_feed_record_images()`). One address shared by a model's records is fetched once.

## How large may a picture be?
- 64 MB (`PG_IMPORT_MEDIA_MAX`), as the content import's (`platform/import-pictures-left.md`). PHP's `upload_max_filesize` does not count: the server fetches the file itself. Before, it was PHP's limit: with the default of 2 MB most photographs of a supplier were refused and the draft came without them.

## How is it fetched?
- By `pg_import_media_store()` (`includes/import/media.php`), the one way a content import, Import Products, the Site API and a feed fetch a file: room on the disk asked first, no inside address, pinned, each redirect checked again, refused where the memory cannot hold it, its kind by its bytes. Stored in the root folder, owned by the feed's maker.

## What if a picture fails?
- It is a line in the run's detail with its reason (size, room, memory, the other site's answer), not a failed record: the product is made without it.
- No later pull fetches it: the item points at the product and a pull writes only price and stock. So a draft made before the limit changed stays without its pictures; a person adds them, or Import Products with the addresses in `image_name`.

## What if a product has many large pictures?
- The step's time is looked at between pictures (`pg_supplier_feed_draft_fetch()`), one is fetched at least. What was fetched, and what failed, is kept in `data/temp/supplier_feed_<id>_drafts_16.dat` and the next step goes on; the product or the variant set is made once all were asked. One picture may still pass the step's end by its own 20 seconds.
- Measured with ten pictures of 8 MB from a server giving 8 MB a second, steps of 5 seconds: two steps of 5.1 s, then the product. In one go it would be about 10 s; it was 2.7 s while each was cut at 2 MB.

Related: docs/memory/commerce/supplier-feed-drafts.md, docs/memory/platform/import-pictures-left.md
