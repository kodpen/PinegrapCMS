---
name: home-page-website-jsonld
description: What JSON-LD the home page writes (2026.11.0): Organization with @id and an ImageObject logo, and a WebSite block beside it naming the site and its language.
module: seo
---

## What does the home page write?
- Two blocks, home page only, under the Structured data switch (`get_page_content.php`): `Organization` (`pg_build_organization_jsonld()`) and `WebSite` (`pg_build_website_jsonld()`). Before this, only the Organization; search engines take a site's shown name from the WebSite block.
- Both take the name and the home address from `pg_home_jsonld_identity()`. The name is `pg_jsonld_site_name()`: the site title, else the host when the title is blank (Site Settings saves a blank one). The BlogPosting's publisher and site author and both breadcrumbs' home step use it too; before, a blank title left every one of them empty and dropped the home step.

## What is in each block?
- `Organization` (`pg_organization_jsonld()`): `@id` home address + `#organization`, name, url; `logo` as `ImageObject` with width and height only when the file row has both. No `sameAs`, address or phone: no setting holds them.
- `WebSite` (`pg_website_jsonld()`): `@id` home address + `#website`, name, url, `inLanguage` (the source language, `pg_tr_source_language()`), `publisher` as `{"@id": home + #organization}`.
- Tests: `tests/seo_home_jsonld_test.php` (pure builders).

## What happens in another site language?
- The language pass (`pg_tr_render_finalize()`) prefixes `url`/`@id` in JSON-LD as before, so both @ids stay matched, and sets every `inLanguage` to the served language (`pg_tr_jsonld_language()`, `includes/translate/render.php`).

Related: structured-data-open-graph.md, core/jsonld-script-escaping.md
