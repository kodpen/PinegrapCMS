---
name: image-settings-and-product-upload
description: Image config keys and defaults, product upload pipeline (image_profile=product), files.image_width/height cache rule, optimizable-percent badge cost.
---

## How are image settings read and what are they?
- `pg_image_settings()` / `pg_image_settings_ready()`: same pattern as `pg_page_noindex_ready()`. Probe ALL SIX columns at once (the upgrade runs six separate `ALTER`s). If columns are missing, embedded defaults apply and the Settings block is hidden.
- `image_product_optimize` = 1: product upload pipeline on.
- `image_product_max_dimension` = 2400: product photo long-edge ceiling.
- `image_product_min_dimension` = 500: warning threshold (Merchant Center 2027).
- `image_file_resize_trigger` = 2560: the resize button on files appears above this.
- `image_file_max_dimension` = 1920: resize target.
- `image_resize_quality` = 82: only when actually shrinking. Plain optimize keeps the old size ladder (85/75/65/60).

## How does the product upload path work?
- The panel's `upload_files` action runs the pipeline only with the opt-in field `image_profile=product` and the shop's `image_product_optimize` on (`pg_upload_image_profile()`, `includes/fn/files.php`), sent ONLY by the product and variant-set screens, and not while the Pictures card's "Compress and scale down" switch is off (`ui/picture-tiles-card.md`). Every other upload is stored byte-for-byte unless it is above the upload size cap (`image-upload-cap.md`).
- The record row is written at upload time with `optimized = 1` + `image_width/height`, so the Files screen shows no badge promising a gain already taken.
- An image picked from the library is never touched (it may be used on a dozen other pages) and gets no size warning. Only a product-screen upload is checked: `upload_files` answers `too_small` when the shortest edge is under `image_product_min_dimension`, and `product_builder.js` lists those files (`image_too_small`); the upload is still accepted (Merchant Center is not mandatory).

## What is the rule for files.image_width / image_height?
- They are a cache, filled only when empty (`pg_file_image_dimensions()`).
- They hold the size as shown, EXIF orientation applied (`pg_image_display_size()`; the stored size only when the orientation cannot be read): a phone portrait stored 4000 x 3000 on its side is 3000 x 4000. Until #11449 the lazy fill, the File Manager and API uploads and Optimize's no-gain answer stored the sideways size while a written file stored the upright one; rows filled before keep theirs until the pixels change.
- Any code that changes a file's pixels MUST write both. The rotate branch did not, and a quarter turn swaps width/height, so the list showed the old size. The resize button now reads these columns, so a stale value becomes a visible bug.

## Why is the optimizable-percent badge expensive?
- `calculate_optimizable_percent($path)` does a full decode + recompress.
- The design files list (`view_design_files.php`) computes the Optimize button's percentage only while the unoptimized image count is <= 30; above that it shows the button without one. The File Manager shows no percentage (#4889).
- Dashboard widget (includes/dashboard/widgets/widget_18.php) never computes; it reads only the cached column.
- Supported types: `jpg`, `jpeg`, `png`, `gif`, `bmp`, `tiff`, `tif`, `webp`. `tif` only in the thumbnail/size list: `optimize_image()` rejects writing it, so offering the button guarantees an error.

Related: docs/memory/platform/image-processing-engine.md
