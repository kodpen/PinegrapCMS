---
name: design-template-record-schema
description: What the built-in design templates preset for record pages: Item page (ItemPage) on every non-article collection form, sample photos ending in .jpg so sample records carry a picture (TP1)
---

## Which schema type does a template form preset?
- Every collection form (`'collection' => 1`) whose records are not articles presets `'schema_type' => 'ItemPage'` (the Schema Type row's "Item page"): rooms, fleet, projects, events, units, menus, staff directories, people, shows, listings and the like. 128 forms (2026.11.0, TP1).
- The article forms set nothing and keep the default BlogPosting: every `blog_new` form (blog, journal, news, notes, insights), the `notice_new` forms (City Hall Public Notices, Ferry Travel Notices), App Studio's Releases (release notes) and the social template's Posts.
- Forum Topics, Community Docs and every request form (contact, newsletter, bookings, enquiries) are not collections: they set nothing; their records have no public page.
- `pg_cf_write_form_settings()` writes it on the form Publish makes (`schema_type` in the form settings, read only after the column exists: `platform/record-page-schema-type.md`). New installs only: an installed site keeps what its form holds.
- A new template's non-article collection form sets it too. Test: `tests/design_template_record_schema_test.php` (its article list is `_test_tpl_rs_is_article()`).

## Why do sample photo addresses end in .jpg?
- A typed picture address is a share picture and a feed enclosure only when its path ends in a picture extension (`pg_resolve_submitted_form_og_image()`, `pg_sw_feed_url_enclosure_xml()`); `https://picsum.photos/seed/<seed>/<w>/<h>` had none, so sample records carried no picture. picsum.photos serves the same picture at `<w>/<h>.jpg`.
- Every template's `$photo` helper (`parts.php` or the template file) returns the `.jpg` form, so page pictures drawn by the helper change with it; the blog sample covers written as literals (`…-post-N/1200/675.jpg`) and the Forum's covers too. Page picture literals outside sample records are unchanged.
- The site's sample blog (`sample_records => 'blog'`, `pg_cf_seed_sample_records()` in `includes/fn/custom_form.php`) uses `.jpg` covers too. The product group fallback photo (`fn/designer.php`) and e-mail designs keep their form: they are not records.
- Readers that match the host only (`pg_campaign_test_sample_photos()`, a template test's prefix) are not affected.
