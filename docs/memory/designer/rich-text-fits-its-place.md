---
name: rich-text-fits-its-place
description: A wide picture, video, table or long word inside a rich text stays inside a phone's screen: marked data-pg-fit where printed, rules in the head's layer pg-fit; which places, heights, what is left
module: rich_text_fit
---

## Why did a page scroll sideways on a phone over a picture in a text?
- A picture with `width="1600"`, or 1,600 px wide without a size, kept that width: neither Bootstrap 5 nor most design templates limit a picture without a class, and the visitor's filter takes off the `max-width:100%` the editor writes ([[rich-text-profiles]]). Measured at 390 px (#24311): a Store blog post and a designed product page were 1,612 and 1,600 px wide.
- The classic sample theme limits the width but not the height: a picture sized in the editor stood 360x900.

## What keeps it in its place?
- `pg_rich_text_fit()` (`includes/fn/rich_text_fit.php`) marks img, iframe, video, embed, object, table and pre with `data-pg-fit` where the text is printed, and the text blocks (p, li, headings…) of a text holding a word of 30 characters or more. `pg_rich_text_fit_page()` gives a page that prints a mark one `<style>` (about 1 KB) at the start of its head.
- The rules stand in the cascade layer `pg-fit`, in `:where()`: every rule of the site's stylesheets wins. The exception is `height:auto!important` for a height written in a picture's style, which nothing else undoes.
- Architect (2027-01-01): the fix is where rich text is shown, never in the stored text. A filter drops `data-*`, and nothing that stores a text calls the function (`tests/rich_text_fit_test.php`).

## What happens to a picture's height?
- Width and height in a style: `--pg-fit:W/H` keeps the shape the writer gave. In attributes: the file's own proportions, only over 320 px wide; a smaller one stays as written. A height alone: `object-fit: contain`, so blank bands on a phone instead of a squashed picture.

## And inside a table cell?
- A width in per cent lets the cell shrink a picture that fits (200 px became 58 beside a long text). So the limit there is 80vw on a phone and none on a wider window.
- Do not set `overflow-wrap` on a table or a cell: it beats the `anywhere` a template's text inherits, and the columns move.

## Which places print marked texts?
- Designed pages: a record's rich text field and the tokens `__description`, `__details`, `__active_cat_description`, `__event_description`, `__event_notes` (`pg_sw_escape_token_values()`), and the texts the variant chooser writes in.
- Classic pages: form item view, form list view, form confirmation, catalog, catalog detail, order form, calendar event view.
- An e-mail gets neither marks nor rules. In the designer's Preview the element edited in place carries `data-pg-fit="typed"`, as the text drawn there is the stored one.

## What is left?
- A table whose columns cannot get narrower still runs over, and so does a picture in a cell wider than the column on a wide window.
- Not marked: page and common regions, item descriptions in the cart, checkout and order screens, rich answers of order forms.
- An imported page's body is design elements, not a text: its pictures are fitted when the import writes it ([[import-page-picture-fits]]).

Related: [[picture-place-kept]], [[wysiwyg-text-binding]], [[custom-form-rich-text]]
