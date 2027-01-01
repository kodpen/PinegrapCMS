---
name: settings-seo
description: Site Settings › SEO as folded rows: Search engines, Site icon, Social sharing, Structured data, AI crawlers, each row's line of state and pill
module: seo_settings_fold
---

## How is the SEO pane drawn?
- Folded rows (`pg_settings_fold()`, `ui/settings-fold-rows.md`) (#12321), opened in one column in #12339 (`settings-seo-open-rows.md`): Search engines, Site icon, Social sharing, Structured data, AI crawlers. Order, names, icons and lines: `includes/fn/seo_settings_fold.php` (`pg_seo_fold_order()`, `pg_seo_fold_face()`, `pg_seo_fold_<part>()`, pure but for `lang()`); `includes/settings/seo.php` reads the facts at its end. Test: `tests/settings_seo_fold_test.php`.
- Icons as boards A and C draw them: bi-search, bi-app-indicator, bi-share, bi-braces, bi-robot (#12451; before, Site icon wore bi-app and Structured data bi-diagram-3).
- Row keys are the card ids without `pgset-` (`seo`, `site-icon`, `social`, `structured`, `ai`); the cards inside keep their ids, fields, scripts and save. A card with nothing to show (no column behind it) has no row.

## What does each row say closed?
- Search engines: "Closed to every search engine" (pill Closed to search, attention) when the Additional robots.txt Content's catch-all group says `Disallow: /` (`pg_robots_catch_all_closed()`).
- Else "The home page asks search engines to stay away" (pill Home page hidden, attention) when the home page says noindex, read as the go-live check reads it (`$seo_home_noindex` in `prep.php`); else "No web browser title yet" (pill Title missing, attention); else "Title and description written" or "Title written, no description yet", then "IndexNow connected" when a key is set.
- Site icon: "No site icon yet", or "Site icon chosen" then "no application icon" / "application icon chosen" where the Application Icon field is drawn. A chosen icon the site does not link (`pg_seo_fold_site_icon_fault()`, as `pg_site_icon_page_head()` decides: file gone from Files, or a PNG whose sizes could not be drawn) says `pg_site_icon_error_text()`'s sentence, pill Not shown, attention (bug hunt #14641).
- Social sharing: "Share card on" / "off", then "default share image chosen"; without the share card switch (no `config_text`), whether the default share image is chosen.
- Structured data: "Off", or "On" then the Google Merchant blocks the site prints (`pg_seo_fold_merchant_told()`): "shipping and returns told to Google Merchant", "shipping told …" (country and rate) or "returns told …" (country and return window). Each block is printed on its own (`pg_product_merchant_jsonld_parts()`); without a country neither typed one is.
- With no typed rate and a method that may be told: "shipping told from the shipping methods", with "returns told too" (`commerce/shipping-markup-from-methods.md`).
- AI crawlers: "Training allowed" / "not allowed", "assistants let in" / "kept out" where the firewall's AI switches are drawn, "llms.txt published" when on.
- The pane arrives with the first row asking for attention open (a closed site, a noindex home page, a missing title, an icon not shown, a share card not drawn), else Search engines.

## What must a change to the pane never do?
- Change a field's name, id or value, a settings key, `seo.save.php` or what a save writes; the pane keeps one Save, and the card ids, anchors and search words stay.
- Move AI crawlers out of SEO (#3908) or change what "Allow AI training" does in the firewall (`waf/waf-ai-training-crawlers.md`).
- Take the IndexNow key here: it is typed in Connections (`connections-indexnow-page.md`); the row only shows the state and the link.
- The board it was drawn from: `settings-last-panes-drawing.md`, boards A and C.

Related: docs/memory/ui/settings-seo-open-rows.md, docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md
