---
name: site-banner
description: The home page's banner of a "Describe it" run (SC6b): drawn by Pinegrap AI on the Artifact Canvas when it may draw, kept in the "Photos" folder; otherwise the free photo stays
module: site_banner
---

## What does the run do with the home page's banner?
- On the run's first page (the home page), the first band marked with photo words that has a sample picture (the intro) asks `designer/site_banner` before the free photos (`style_designer_siterun.js`, step `banner`, line "Drawing a banner for … on the Artifact Canvas").
- Drawn: the banner is that band's first picture; the band asks one free photo less (a carousel's other slides still get free photos). Only the first page asks, once a run.
- Refused or failed: the band asks all its free photos as before (`designer/site-photos.md`) and the run goes on.
- The last line says what happened: "Pinegrap AI drew the banner of the home page on the Artifact Canvas; it is in the Photos folder." or "The banner of the home page was not drawn on the Artifact Canvas: <reason>".
- Stop during the banner stops as during the photos; "Go on" waits for the drawing under way (never a second one) and places it, also when the Stop came during the photos after it.

## Who may have it drawn?
- `pg_site_banner_refusal()` (`includes/fn/site_banner.php`): Pinegrap AI set up with its application's permissions (`pg_ai_write_problem()`: `ws_ai_missing()` and the daily drafts allowance on), the asker's "May use assistants" (`ws_user_may_use_assistants()`), Pinegrap AI not on hold (`pg_ai_state()`), the file versions table and a server that draws a canvas (`pg_image_draw_can()['svg']`). Any refusal answers `off: true` with the reason.
- The drawing is one SVG layer: with `shapes` asked, a server without librsvg passed the check, took a draft and never drew.
- The state is `pg_site_banner_state()`, which the Studio Assistant's drawing asks too (`designer/assistant-page-photo.md`).
- A drawing takes one draft of the site's daily allowance (`pg_ai_write_usage_take()`); 4 requests a minute a person.

## How is it drawn and kept?
- Pinegrap AI answers one SVG of 1600 x 900, no words in it, from the intro's photo words, the brief's name and line, the writer's shared rules (`pg_ai_prompt_rules()`) and the canvas guide draw_canvas gives (`ws_canvas_guide_text()`), by its part Illustration, in at most 120 elements without filter, mask or blend mode (`workspace/agent-canvas-guide-illustration.md`).
- The drawing always fills the 1600 x 900 board (`pg_site_banner_board()`): the size the model wrote becomes its viewBox. Before, a model's 800 x 450 or unsized SVG was kept as a small, blurred banner.
- The SVG goes the draw_canvas way: `ws_canvas_from_svg()` into a canvas document (maker Pinegrap AI), `pg_image_draw_document()` to a PNG on the server; no browser draws it, so a server that cannot draw refuses.
- The PNG is a site file in the public folder "Photos" under the top folder (`pg_design_ai_attach_top_folder()`, as the free photos), named "Banner <words>"; its document is the file's newest version (source agent, picture server), so it opens in the Artifact Canvas with its layers.
- The answer: `banner` {url, alt, width, height}; no id, so the run's skip list never holds it.

## How is it wired?
- The action `designer/site_banner` (`includes/panel/designer.php`, in the page cache's clean list) and the run host's `banner` (`_pgApiPost('site_banner', ask)` in `_sdSiteRunHost()`).

## Tests?
- `site_banner_test.php` (the refusal, the input, the messages, the SVG taken out, its board), `site_run_test.php` `test_site_run_banner` (drawn, refused, failed; the line; the photo ask one less).
