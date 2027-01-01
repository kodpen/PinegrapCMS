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
- Through `pg_import_media_get()` (no inside address, pinned, each redirect checked again), its kind by its bytes (`pg_import_media_picture()`), stored by `pg_file_store_upload()` in the root folder, owned by the feed's maker. All are the import's (`includes/import/media.php`).

## What if a picture fails?
- It is a line in the run's detail with its reason, not a failed record: the product is made without it.
