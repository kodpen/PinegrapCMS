---
name: site-keeper-checks-unread-parts
description: What the Site keeper's checks of a template page, a change's pictures, names, whose words, article fields, the closed list and repeated acts answer of a text a pattern could not read to its end
---

## What does each check answer of a text it could not read to its end?
The rule stands in `site-keeper-before.md` (`ws_keeper_reading()`): not read is not clean, and never an empty text.
- Template page (`site_keeper_page.php`): markup counts as code, a name as one of a legal page, so the page is no template and a new page gets no such title. A design or a shared component that is no whole JSON is lost, which counts as a form.
- Pictures (`site_keeper_pictures.php`): an icon, a style, an `img` tag or a text whose tags were not all read is a picture nobody can read (`null`): the change waits with `drawn`.
- Names for the second check (`site_keeper_second_names.php`): a name not read is given to it as it stands, however short, its broken letters mended.
- Whose words (`site_keeper_whose_words.php`): an opened record whose answer was not all read counts as another hand's, a duty's text filled by an event as filled with that record's values; a row whose tag was not read names no record and stands without its words. A page tool's text the pattern could not be tried on gives way to a sentence that says so (`WS_KEEPER_WORDS_NOT_READ`).
- Article fields (`site_keeper_article_fields.php`): a field's name is no picture's; a category not read is left out and named as left, not taken as none given.
- The closed list (`site_keeper_alone_list.php`): the entry is dropped, the duty's text states no number, and the wake reaches no record.
- Repeated acts (`site_keeper_guards.php`): a name not read, of the change or of an act in the journal, counts as done before: it waits as `repeated`.

Tests: `tests/site_keeper_reading_parts_test.php`, `tests/site_keeper_reading_test.php`.
Related: docs/memory/workspace/site-keeper-before.md, docs/memory/workspace/site-keeper-checks.md
