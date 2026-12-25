---
name: stored-picture-stamp-output
description: A ?v= stamp stored in a region is written afresh at output by pg_version_assets(), so a picture changed by any door (Rotate, Optimize, delete and upload again, FTP) shows at once
module: asset_version
---

## What happens to a `?v=…` stored in a page's content?
- `pg_version_assets()` (`includes/fn/asset_version.php`) takes a stamp of its own form off a local file's address and writes the file's change time now: `?v=` and nine digits or more as the whole query of a `src`, `href` or `poster`, or of a `url()` in a `style` attribute or a `<style>` block, or `v=` with nine digits or more at the end of a `srcset` address.
- An address without a stamp in the same places gets one, a `#fragment` after the name kept (`icons.svg#cart`, `film.mp4#t=0.5`).
- The stored content is not changed.
- Left as written: `?v=2`, an address with other parameters after `v=`, `?w=300&v=…` in a `src`, another host, an address that names no file here, a document (`price-list.pdf`): its link keeps one address and the file is asked again (`platform/get-file-script-revalidate.md`).

## And a `url()` inside an uploaded `.css` file?
- `get_file.php` sends the file with its local pictures stamped the same way (`pg_version_css()`; `data:`, another host and a file that is not here stay as written), after the folder's access check (#18526). Cost: about 1 ms for 500 KB with 80 pictures.
- The stylesheet is as new as the newest of itself and its pictures (`pg_css_version()`): its `Last-Modified` and its own `?v=` in a page move when a picture is replaced, so no 304 keeps the old copy.
- Not caught: a picture replaced by one with an older change time than the stylesheet (an FTP client that keeps times).

## And markup or an address sent to a script?
- The output pass does not see an AJAX answer or a value escaped into a script: the variant answer (`get_product`), the designed variant payload and the classic product page's script stamp theirs with `pg_file_page_address()`, `pg_file_script_name()` and `pg_version_html_answer()` (#18550). A new answer that names a picture does the same.

## What was wrong before?
- An address with any query was left alone. A region saved inline before the editor cut the stamp kept it, so a picture changed later kept its old address, and visitors saw the old picture for up to a week.

## Why at output and not in each door?
- The doors that change a file's bytes under its name are many: Rotate, Optimize and Resize in the File Manager and the picture menu, the file window's Save of an SVG, a file deleted and uploaded again, FTP. A hook in each is forgotten in the next one; `pg_img_fit_tags()` works at output for the same reason (`responsive-images-replaced-file.md`).
- The Artifact Canvas also takes the stamp out of the stored regions (`ui/replaced-picture-stored-version.md`); the two do not disturb each other.

## Can an upload replace a picture under its name?
- No: `get_unique_name()` gives a taken name a `[1]`. The Edit File screen is retired. The name comes back only when the old file was deleted first.

Tests: `tests/stored_picture_stamp_test.php`, `tests/replaced_background_stamp_test.php`, `tests/uploaded_css_picture_version_test.php`, `tests/replaced_product_picture_test.php`. Related: docs/memory/ui/inline-editor-picture-address.md
