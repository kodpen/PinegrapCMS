---
name: design-template-blog-post-rich-text
description: The text of a blog post is a rich text field in every shipped template with a blog form; the test that holds a new one to it, sample posts, wide pictures, older sites
module: designer
---

## Is a blog post's text rich text in the shipped templates?
- Yes, in every template whose files have a `blog_new` page (57 on 2027-01-02): the `content` text area of the blog form carries `_cf` `wysiwyg => true`, and the post page binds `content` to a `div`. In News and Magazine the field is named `body`. News, Magazine and Forum had it from the start, Store, Hello, Cafe, Clinic, Boutique, Bookshop and Playground since #24308, the other 47 since #24402.
- Symptom fixed: a post imported from WordPress lost its headings, tables, links and pictures, as the field was plain.
- Only the post's own text: the summary, comments, reviews and every field a visitor fills stay plain.
- Architect (2027-01-01): before the release, in newly installed templates only, no schema change.

## What must a new template do?
- Give the blog form's `content` the setting: `$textarea(…, 'content', 14, true, array('wysiwyg' => true))`. `tests/design_template_blog_post_rich_text_test.php` reads the list from the folder, so a template that forgets it fails there.

## Does a wide picture or table stay in its column?
- Yes since #24311, where the text is printed and not in a template ([[rich-text-fits-its-place]]). Measured in the 47 templates of #24402 at 1,280 and 390 px with a 1,600 px picture and a 1,500 px table: both stay in the column and the page does not scroll sideways (confirmed 1, 2027-01-02).

## How are the sample posts written?
- As plain text, paragraphs with a blank line between them: `pg_cf_seed_rich_value()` makes each a `<p>` when Publish writes the records ([[custom-form-rich-text]]), in every language. Bikeshop also uses single line breaks (each a `<br>`); Forum's are written as HTML.

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. There the switch "Rich-text Editor" of the field does the same; posts already written as plain text lose their line breaks with it.

Related: docs/memory/designer/custom-form-rich-text.md, docs/memory/platform/import-record-texts.md
