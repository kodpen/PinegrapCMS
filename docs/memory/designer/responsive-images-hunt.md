---
name: responsive-images-hunt
description: Bug hunt of responsive images on published pages (2026-12-13): srcset/sizes, the Image element's <picture>, derivative requests; what was fixed, what read clean
module: image
---

## What did the hunt cover?
- `pg_img_responsive*`, `pg_image_delivery_formats()`, `pg_img_prefetch()`, `pg_version_srcset()`, the image case of `_render_content_html()` and the derivative request in `get_file.php`, on a sandbox page at 1,440 and 390 px.
