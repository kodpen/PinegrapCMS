---
name: design-template-news-pages
description: News Portal 1.4.0: the front page on News: Trending Topics and Category Columns, motion on the public lists, what stays still, the theme check, the test
---

## What does the front page place from the News & Magazine family?
- Under the hidden `h1`: News: Trending Topics (`news-trending`): a "Trending" label and eight topics, each `{{page:search}}?query=<topic>` (the topic's own words, `rawurlencode()`), in a named region (`role="region"`, `aria-label` "Trending topics", `tabindex="0"`). The topics are sample words the newsroom changes.
- The other sections' band is News: Category Columns (`news-category-columns`): per column a head with the section's title link (`pn-sec-title h5`, the section's colour) and a "See all" link to the same page that names the section in hidden text, over the section's `home_<key>` list (newest story with its picture, two headlines). The tip tile stays the last column.

## Why are the topics pn-pill and not the block's outlined buttons?
- The block draws `btn-outline-secondary` pills; the template forbids an outlined button with words (too faint in the plain palette's dark scheme, `test_news_css`). The topics take the template's own `pn-pill` in its `pn-strip`: theme colours, the accent dot, the strip's focus scrolling and fade.

## Where does it move?
- `$fx` / `$rise` / `$list_in` (the same shape as the store template's): a widget's list fades in on a plain wrapper, never on the widget node.
- Front: the lead grid fades in on load; Featured, U.S., World, the columnists and the latest news fade in on view; the section columns rise one after another (stagger 80).
- A section page's list fades in on load; Opinion's columnist cards rise (100) and its latest columns fade in; the writers directory rises (80); under an article the Latest news list fades in.
- Still: the article itself (the `blog_post` widget), the author desk, the tips, contact and newsroom pages (forms and work lists).

## What was not placed, and why?
- Weather, markets and Live Coverage: sample values only (`designer-block-motion.md`); a news site would print made-up readings. Author Box: the writers page lists by `?author=` from the articles' byline and has no record of a writer to fill it.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-news&page=<key>&look=<look>&palette=<palette>&still=1`, reduced motion, dark by `data-bs-theme`, `pg_contrast.js` over `<main>`: home, politics, opinion, author in royal, warm-mono, cobalt × modern-sharp, paper × light, dark at 1440 and 390 px: no text under its minimum, no sideways scroll, no PHP message, no script error. The article page answers 404 in the preview.
- "Transit" translates as "Teslimat Süresi" in the shared keys (delivery time), so the topic is "Public transport".

## Which test covers it?
- `tests/design_template_news_pages_test.php`: version, every `_fx` kept by `pg_fx_normalize()`, none on a widget node, the article and the forms still; the topics' search links, pills and region; seven column heads whose two links match and whose hidden text is the title.

Related: docs/memory/designer/design-template-news.md, docs/memory/designer/designer-blocks-news-maintenance-creative.md
