---
name: legacy-content-tags-text
description: A region tag written inside page or common region content (an example such as <system>page</system>) stays text when the content moves into a tree; a style's region tags without a name in the move
---

## Is a region tag inside content a region after the move?
- No. Architect (2027-01-01): a tag written inside content stays what classic shows; no region is drawn from it. The style's own tags, outside content, keep their regions.
- `pg_di_content_tags_as_text()` (`includes/designer_region_import.php`) runs on page region and common region content before it is made nodes, in the bulk move and in the editor's "Move page content into the page" and "Make shared component" alike (PR #24355).
- Symptom before: six pages of the Turkish starting site (photo-gallery-widget, staff-directory-widget and others) drew the named page's region a second time, or lost the words.

## What does classic do with each tag in content?
- `get_page_content.php` fills the regions in this order: designer regions, PHP, dynamic, ad, login, menu, menu sequence, mobile switch, tag cloud, PDF, system and comments block, common regions, page regions.
- Page region content is put in last: only `<pregion></pregion>` is filled, with the page's next row, and the last tag of the page then stays empty (`pg_di_page_region_rows()`, measured 2027-01-01). Every other tag stays an element the browser does not know, and only its words show.
- In common region content `<pregion></pregion>` alone is filled; it stays a region node. A `<cregion>` there is filled only when the same page places that region after this one; it is taken as text.
- `<if>` and `<else>` in content decide nothing: both texts show.
- Designer region content is put in first, so its tags are filled and stay regions.

## What is written in place of the tag?
- `<bdi>`, an inline element with no look of its own. Not `<span>`: the starting sites' theme styles every `span` (`font-weight: 400`, `vertical-align: middle`), which took the bold away. The moved tag cloud's spacer is a `<bdi>` for the same reason.
- `<menu>` is a list to the browser and stays one, as `<menu role="list">`: the passes look for `<menu>` alone.
- An empty tag and a comments block marker go; in an attribute or a text area the tag is escaped, in a script its closing tag is.

## What becomes of PHP written in the content?
- PHP written in a page region or a common region stays text when the region is converted, as on the classic page, whatever `PHP_REGIONS` says. No Custom PHP element is made of it; that is for designer regions only.
- `pg_di_content_code_as_text()` before the converter: a PHP tag between elements becomes the comment a browser reads it as, elsewhere `&lt;?`; a `<!--pg-` marker becomes an inert comment. `pg_di_content_tree_as_text()` applies both rules to the tree, as the parser decodes attribute values.
- Measured (2027-01-02), a marker written ten ways into all 861 page and common regions of the Turkish starting site: 0 ran on its 181 pages, after the bulk move and after the functions behind the editor's two buttons, with PHP regions on and off.

## What of a style's region tag without a name?
- `<tcloud></tcloud>` is the cloud of the site's first search results page. The move names it after that page (`pg_classic_style_search_page()`), and it becomes the Tag Cloud widget.
- Any other region found by its name (menu, menu sequence, ad, login, common, dynamic) draws nothing in classic: `pg_classic_style_nameless_regions()` leaves it out of the frame.
- Symptom before: the page `site-search` of both starting sites was not saved, "A region element of the page has no region chosen." (`_vt_walk()`).

## Was a page moved before this mended?
- No: only an unreleased version made such pages.

## Tests?
- `tests/page_region_blocks_test.php`, `tests/common_region_component_test.php`, `tests/classic_style_design_test.php`.

Related: docs/memory/designer/legacy-page-parts.md, docs/memory/designer/page-region-into-page-tree.md
