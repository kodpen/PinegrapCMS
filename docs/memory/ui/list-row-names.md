---
name: list-row-names
description: Orders, products, submitted forms, pages and files lists: row box names, SEO links, No Image, folder access by icon and word, names and descriptions that wrap instead of a cut
module: seo, auth
---

## How is each list row's box named?
- "Select {var:1}" with the row's name, as in the contacts list: an order by its number, else its billing name, else `#id` (an incomplete order has no number); a product by its name; a submitted form by its form name and reference code (`view_orders.php`, `pg_product_list_row()`, `pg_submitted_form_list_row()`).

## Why do the SEO links carry an aria-label?
- Their text is only the score number or a dash (`pg_seo_render_bar()` in root `seo.php`), so a link read "85, link". `pg_seo_link_name()` (`includes/fn/seo.php`) gives the score, or that it is not calculated yet, and "Click to see the analysis." to the SEO column's link of the pages, products and submitted forms lists; its hover label is the same text (`ui/list-seo-details.md`).

## How is the No Image placeholder named?
- `pg_product_image_cell_content()` prints the svg with `role="img"` and `aria-label` No Image: a `role="img"` takes no name from its `<text>`.

## How is a folder's access level shown in the pages and files lists?
- The folder cell's colour class (`.public`, `.private` …) was the only sign. `pg_folder_access_mark()` (`includes/fn/auth.php`) puts the file manager's icon for the level (`includes/panel/explorer.php`, aria-hidden) and a visually-hidden `get_access_control_type_name()` before the aria-hidden folder ligature.
- The pages list shows the access that holds (`pg_page_list_folder_access()`, over `get_access_control_type()`): a folder made in the File Manager stores NULL ("as the folder above"), and read from the column its cell had no mark and logged "Using null as an array offset" on PHP 8.6 a row (#22963). No query a row: the folders are read once. The themes list asks the same; the design files list shows no access.

## Why do folder names, descriptions, labels and shipping names wrap?
- They were cut in a 100px (folder, about 7 letters) or 200px box with `text-truncate`; the full text sat only in a td `title`, which `pgBindTitlePopovers()` turns into a hover popover on a cell that takes no focus, so keyboard, touch and zoomed users never read it (#3170).
- `pg_folder_list_name()` (`includes/fn/auth.php`) prints access mark, ligature and the name as `badge … text-wrap text-break`; the cell carries `text-wrap`, since `table.chart td` is `nowrap` and BS6 `.badge` sets `nowrap` itself. Used by the files, pages, design files and themes lists.
- Descriptions (files, design files) and form field labels sit in `<div class="text-wrap text-break" style="max-width:20rem;">`, with no title. The shipping method Name and Message cells add a floor (`min-width:12rem` / `15rem`, message up to `24rem`): without one DataTables squeezed them to 103 and 122 px at 1280 px and a short message ran to 3-7 lines (#5564).
- A form's `information` field keeps the 200px cut preview with its title: it is sanitized rich text that can run to paragraphs.

Test: `tests/list_row_names_test.php`, `tests/list_names_wrap_test.php`.
