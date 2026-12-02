---
name: record-page-schema-type
description: A custom form chooses the schema.org type of its record pages (BlogPosting, Article, NewsArticle, ItemPage, none) and their author; what each writes, where each is stored, read and set.
module: seo
---

## Which type does a record page's JSON-LD carry?
- The form's `custom_form_pages.schema_type` (2026.11.0, step 11.0.55, #2182; VARCHAR(32)): `BlogPosting` (default, what every record page wrote before), `Article`, `NewsArticle`, `ItemPage` (2026.11.0, LD2) or `none`. `pg_record_schema_type()` reads any other word, '' included, as BlogPosting; the list is `pg_record_schema_types()`.
- `get_page_content.php` reads it for the resolved record's form (`pg_form_page_schema_type($pg_blog_form['page_id'])`) and passes it as `type` to `pg_build_blogposting_jsonld()` (author rules: `structured-data-open-graph.md`).

## What does each type write?
- BlogPosting, Article, NewsArticle: headline, url, mainEntityOfPage, description, `image`, `inLanguage`, `articleSection`, dates, author, publisher.
- `inLanguage`: the source language (`pg_tr_source_language()`). `articleSection`: the labels of the record's category-role field (`rss_field = 'category'`), read by `pg_record_schema_sections()` through `pg_sw_feed_categories()` as its feed items name them; one label is a text, several a list, none leaves it out.
- `image` is an `ImageObject` (`pg_record_schema_image()`): width and height only when the file row knows both.
- ItemPage, for a record that is not an article (a room, a car, a project): only `name`, `url`, `description`, `primaryImageOfPage` (the same ImageObject) and `dateModified`; no headline, author or publisher. The `BreadcrumbList` is written for it as for the articles.
- Test: `tests/record_schema_type_test.php`.
- `none` writes neither the record block nor its breadcrumb: the page's own JSON-LD (and the site's) is left as the only description. Open Graph article tags are not affected.

## Why only these types?
- Decision #2475 (option A): one column, same builder; ItemPage came with the structured data plan (no schema change: the word fits the column). WebApplication / SoftwareApplication need field bindings (`applicationCategory`, `offers`) and are added only if a later plan asks; `offers.price` must never be invented.

## Where is it set?
- Classic form settings: `pg_page_form_schema_type_row()` in `includes/forms/page_form.php`, under the Schema Author rows; ItemPage is labelled "Item page", the others by their word.
- Visual designer: the custom form widget's "Schema Type" row (`style_designer.src.js`, its own list of the five words, "Item page" by `_sdT()`, `data-s="schema_type"` on the page's `formSettings`), loaded and saved by `pg_cf_load_page_form_settings()` / the page form save in `includes/fn/custom_form.php`.
- Every reader and writer waits for the column (`pg_record_schema_type_setting_ready()`): files land before the upgrade runs. Test: `tests/record_schema_type_test.php`.

## Where is the author choice set?
- `custom_form_pages.schema_author` (rules: `structured-data-open-graph.md`). Classic form settings: `pg_page_form_schema_author_rows()` in `includes/forms/page_form.php`.
- Visual designer: the custom form widget's "Schema Author" select under Schema Type (`data-s="schema_author"`): the contact, the site, or a field of the form (no file upload or information field). The editor holds a field by its name (`field:<name>`), since a field added in the same save has no id: `pg_cf_load_page_form_settings()` reads `field:<id>` as `field:<name>` (`pg_cf_editor_schema_author()`), and `pg_cf_reconcile_page_form()` writes it after the fields with `pg_cf_template_schema_author()`, never for a form only shown on the page (`read_only`). A field no longer on the form is the contact on both sides; a field renamed after the choice falls back to the contact until it is picked again.
- Test: `tests/custom_form_schema_author_test.php` (both directions and the round trip).
