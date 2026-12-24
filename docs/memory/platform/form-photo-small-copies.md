---
name: form-photo-small-copies
description: A form's image field gets small copies (?w=, ?f=) behind the original's own access check: who may ask, private caching, no EXIF, when copies are deleted, which lists print srcset, the reviewer's entry
module: record_files, application_my_reviews
---

## May a photo sent through a form have smaller copies?
- Yes, an image field's file (`form_fields.collection_kind = 'image'`, `pg_record_file_photo_ids()` in `includes/record_files.php`), #19377. Symptom: a public list of 24 phone photos sent every original, 53 MB on a phone; now 4.5 MB.
- The original stays as it was stored: its own address is never negotiated to WebP (`image-same-address.md`), `?f=original` sends it.
- No copies: a plain upload field, signatures, comment, chat and message attachments, product form uploads, volunteer and ERP documents.

## Who may open a copy?
- Whoever may open the original, decided once: `get_file.php` makes or finds a copy only after its attachment check. A copy has no address, check or link of its own; `data/cache/img` answers 403. Never add a second check.
- `Cache-Control: private` as the original; in a review `private, no-store`.
- Nothing makes them ahead: the warm-up leaves attachments out.

## What does a copy hold?
- Pixels turned upright and the colour profile. No Exif, so no camera, date or place.

## When does a copy go?
- With the photo, at once: `pg_image_derivative_forget($ids)` after the file is off the disk, in `pg_record_files_delete()` (record, field, replaced file, History), `_pg_privacy_erase_apply_files()` (erasure, retention rule) and the File Manager's four doors. It also clears what Clear caches set aside. A new door that deletes a form's file calls it, in that order.
- A copy being made while its photo is deleted is removed by its own request (`pg_image_derivative()` looks for the source after writing).
- The daily sweep stays the net. A photo changed under its name (Artifact Canvas) leaves an old copy no address reaches until the next copy of that width or the sweep.

## What keeps a public form from loading the server?
- The fixed widths, the two encode slots, `.skip` and `.try` (`image-derivatives.md`). A request waits up to 4 s for a slot (`pg_image_derivative_waited()`): answered busy at once, the first visit of 24 new photos was sent 22 originals.

## Who asks for the small copy?
- Designed lists and record views: `srcset` from `pg_img_responsive()`. It ends at 1920 px for a form's photo (`$whole` false): a 2x desktop took every original.
- Edit Submitted Form: `?w=480` for its 240 px picture.
- Not: classic list and item views (their layout writes the tag), share pictures and feeds, the API (`url` is the original).

## What does a reviewer see?
- In My reviews and on an outside juror's page an image field shows its photo above the link, at most 640 x 480, never enlarged (#19379); pressed, the original opens in a new tab.
- Copies come through the review's own page (`&file=<id>&w=`): `pg_application_review_file()` answers for original and copy alike. A field blind review hides has neither.

Tests: `tests/form_photo_small_copies_test.php`.

Related: docs/memory/designer/designer-form-uploads-for-readers.md, docs/memory/designer/record-file-ownership.md, docs/memory/designer/photo-contest-hunt.md
