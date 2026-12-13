---
name: responsive-images-replaced-file
description: A replaced file in a stored srcset: the version stamp, and a narrower file's widths fitted at output by pg_img_fit_tags() (#15347); why output time and not a page rebuild
module: image
---

## How are cached derivatives invalidated?
- `pg_version_assets()` (output stamp, `includes/fn/output.php`) also versions every local address in a `srcset` (`pg_version_srcset()`, `&amp;v=<mtime>`), so a replaced file is not served from a browser or CDN copy of its derivatives.

## What went wrong before #15347?
- `page_tree_code` keeps the srcset drawn at publish (`pg_img_responsive_sets()`). A file replaced by a narrower one (1200 px by 600 px) kept `?w=960 960w` and `photo.jpg 1200w`; `get_file.php` answers a width above the file with the whole file, and a 390 px phone at 2x drew it 244 px wide instead of the column (366 px) until Rebuild Page HTML (#15347).

## What happens now?
- `pg_version_assets()` (`includes/fn/output.php`) first runs `pg_img_fit_tags($html, 'pg_img_current_width')` (`includes/fn/image.php`) on the page as it leaves.
- On each `<img>`/`<source>`: a derivative (`w=` in its query) at or above the file's width now is dropped; the whole-file candidate (no `w=`, any format) takes the file's width; a cap `(max-width: Npx) 100vw, Npx` above it in `sizes` is lowered to it. A pixel `sizes` (`300px`) stays.
- Touched only when every candidate has a `w` descriptor, all name one file and none has its own `v=` (a list written by hand is left). A file that became wider keeps its list: the old cap keeps the old layout.
- `pg_img_current_width()`: one header read (`pg_image_oriented_size()`) per JPEG/PNG/WebP address per request; 0 for anything else. Tests: `tests/image_replaced_width_test.php`.

## Why at output and not a rebuild of the pages that show the file?
- Every door that changes a file's pixels is covered with no hook in each: Edit File replace and save, the Artifact Canvas save, Optimize/Resize, an upload under the same name, FTP, the API.
- A rebuild limited to the pages whose tree names the file needs a search of every `page_tree_json` per save, and a file shown on hundreds of pages does not fit in one request (Rebuild Page HTML needs several 15 s presses). The output pass costs one image header read per distinct picture per request, as widget images already do (`pg_img_responsive()` at request time).
- Rebuild Page HTML still writes the fitted list into `page_tree_code` when it runs.

Related: docs/memory/designer/responsive-images.md, docs/memory/designer/page-html-rebuild.md
