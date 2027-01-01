---
name: design-template-blog-post-rich-text
description: The text of a blog post in the Store, Hello, Cafe, Clinic, Boutique, Bookshop and Playground templates is a rich text field; sample posts, which templates still have a plain one, older sites
module: designer
---

## Is a blog post's text rich text in the shipped templates?
- Yes in Store, Hello, Cafe, Clinic, Boutique, Bookshop and Playground, as in News, Magazine and Forum: the `content` text area of the `blog_new` form carries `_cf` `array('wysiwyg' => true)`, and the post page binds `content` to a `div`.
- Symptom fixed: a post imported from WordPress lost its headings, tables, links and pictures, as the field was plain.
- Only the post's own text: the summary, comments, reviews and every field a visitor fills stay plain.
- Architect (2027-01-01): before the release, in newly installed templates only, no schema change.

## Which templates still have a plain field?
- Found 2027-01-01: the other 47 with a `blog_new` form, in their `account.php` (Law, Bakery, Hotel, Gym and so on). Their post page already binds the text to a `div`, so the `_cf` setting and the sentence on the canvas are what is missing.

## Does a wide picture or table stay in its column?
- No (sandbox, 2027-01-01): a 1,600 px picture makes the page scroll sideways at 1280 and 390 px, and a six-column table is wider than the column at 390 px. It is a fault of the place that prints rich text, not of a template; News contains it with rules of its own (`.pn-body`).

## How are the sample posts written?
- As before, paragraphs with a blank line between them: `pg_cf_seed_rich_value()` makes each a `<p>` when Publish writes the records ([[custom-form-rich-text]]), in every language.

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. There the switch "Rich-text Editor" of the field does the same; posts already written as plain text lose their line breaks with it.

Related: docs/memory/designer/custom-form-rich-text.md, docs/memory/platform/import-record-texts.md
