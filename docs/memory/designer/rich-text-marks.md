---
name: rich-text-marks
description: The Anchor button of a record's rich text editor on the site: a mark is printed as id="t-<name>", links in the same text follow it, and pg_text_marks.js leads #name to it
module: editor
---

## How does a link to a mark (Anchor button) in a record's text work?
- `pg_sanitize_rich_text()` prints a mark with a prefix of its own, `id="t-<name>"`, and rewrites the links to it inside the same text to `#t-<name>`. An `<a name>` of an old text and an `id` typed on a heading in the source are marks too. Before (#19498) the filter removed both, so a link to a mark led nowhere.
- The prefix keeps a text from taking a name the page's own scripts use: a bare `id` or `name` never reaches a page from a text.
- Architect (2026-12-24, request 5563): the prefix, the links rewritten, what is stored stays as typed, the site leads `#name` to the mark when no element has that name, and the editor's dialog gets no new field.

## Which form does a name take?
- `pg_rich_text_mark_name()`: letters and digits of every alphabet (`çapa`, `قسم`, `第一章`), `-` and `_`; any run of other characters is one `-`; at most 100 characters; upper and lower case are kept. A name without a letter or a digit is no mark. `t-` in front is not added twice.
- `cleanName()` in `assets/js/pg_text_marks.js` is its twin: change both.
- A feed item and an e-mail carry the prefix on the mark and on its links alike, so a link there leads to its mark.
- The same name twice in one text: the first keeps it. The same name in two records of one list page: both print it, and the browser goes to the first on the page.

## Which address leads to a mark?
- `page#t-name` needs no script. For `page#name` (another page, an e-mail, a menu) `pg_text_marks.js` replaces the address by `#t-name` on load and on `hashchange`, only when no element has the name and the mark exists.
- It gives the marks a `scroll-margin-top` as high as the fixed or sticky header, so a mark does not hide under it (a header that hides on the way down counts: it is back on the way up), and leaves out smooth scrolling under reduced motion.
- Once the page stands still, `land()` looks again and goes to the mark anew, three times at most: with smooth scrolling and pictures that load on the way the browser alone stopped 900 to 1,700 px short (template pinegrap-news). The visitor's wheel, touch, press or key ends it; Back, Forward and a reload keep the place the page was left at.
- `pg_rich_text_marks_inject()` adds the file only to a page that prints a mark, in the page's last pass (`pg_tr_finalize()`), so a classic page, a designed one and a shared component are all covered.

## Which profile keeps the name as typed?
- `'editor'`: the staff list with the marks and links untouched, for a text that goes into the staff's editor or is stored by them. It is never printed. `'staff'` and `'visitor'` print the prefix.
- The Anchor dialog (CKEditor) refuses a name with a space; such a name comes from the source view alone.
- `pg_rich_text_marks_typed()` takes the prefix off a text changed in place on the site's Preview, before it is stored.
- A visitor's answer is stored filtered, as before, so its marks are stored with the prefix.

Related: [[rich-text-profiles]], [[feed-full-text]]
