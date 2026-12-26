---
name: home-page-website-jsonld
description: What JSON-LD the home page writes (2026.11.0): Organization with @id and an ImageObject logo, and a WebSite block beside it naming the site and its language.
module: seo
---

## What does the home page write?
- Two blocks, home page only, under the Structured data switch (`get_page_content.php`): `Organization` (`pg_build_organization_jsonld()`) and `WebSite` (`pg_build_website_jsonld()`). Before this, only the Organization; search engines take a site's shown name from the WebSite block.
- Both take the name and the home address from `pg_home_jsonld_identity()`. The name is `pg_jsonld_site_name()`: the site title, else the host when the title is blank (Site Settings saves a blank one). The BlogPosting's publisher and site author and both breadcrumbs' home step use it too; before, a blank title left every one of them empty and dropped the home step.

## What is in each block?
- `Organization` (`pg_organization_jsonld()`): `@id` home address + `#organization`, name, url; `logo` as `ImageObject` with width and height only when the file row has both. `telephone` is the organization's phone as typed, absent without one (`organization-phone.md`). No `sameAs` or address.
- `WebSite` (`pg_website_jsonld()`): `@id` home address + `#website`, name, url, `inLanguage` (the source language, `pg_tr_source_language()`), `publisher` as `{"@id": home + #organization}`.
- Tests: `tests/seo_home_jsonld_test.php` (pure builders).

## Do record pages name the same Organization?
- Yes (#15561): the Organization id is made in one place, `pg_organization_jsonld_id()` (home address + `#organization`, '' for a blank address). The home Organization, the WebSite's `publisher`, and a record page's site-as-author (`pg_blogposting_author_node()`) and `publisher` (`pg_blogposting_publisher_node()`) all use it.
- Symptom fixed: a BlogPosting, Article or NewsArticle page described the site with an author and a publisher Organization carrying no `@id`, so a reader of the structured data saw two or three unrelated organizations of the same name instead of the home page's one.
- With no home address known the record nodes carry no `@id`, as before. A `Person` author has none. Test: the shared-id case in `tests/seo_home_jsonld_test.php`; node shapes in `tests/seo_author_name_test.php`.

## What happens in another site language?
- The language pass (`pg_tr_render_finalize()`) prefixes `url`/`@id` in JSON-LD of this site's host with the served language (`pg_tr_rewrite_url()` keeps the `#organization` fragment), and sets every `inLanguage` to the served language (`pg_tr_jsonld_language()`, `includes/translate/render.php`).
- Every page served in one language rewrites the same id the same way, so the home Organization, the WebSite publisher and a record page's author and publisher still share one `@id` there (for example `https://example.com/en/#organization`). Each language has its own id, as for every other `@id`.

Related: structured-data-open-graph.md, core/jsonld-script-escaping.md
