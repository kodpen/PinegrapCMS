---
name: site-button-box-guide-icon
description: The "AI agent guide" icon in the button box over a site page: who gets it, where it stands, its language, what keeps a theme's link rules off it, the focus ring, the room the staff strip leaves
module: site_button_box
---

## What does the button box say of the guide?
- One icon link (`bi-robot`) after the full-screen button, before the collapse arrow: `#software_agent_guide_link`, to `agent_guide.php` (`pg_agent_guide_url()`), new tab (#23769). `pg_site_box_guide_html()` and `pg_site_box_guide_css()` in `includes/fn/site_button_box.php`, loaded by `get_page.php` with the toolbar alone. Decision: `workflow/decisions-made-product-483.md`.
- Why an icon: the bar over a site page is a frame a page reader does not enter, and the box holds icons only. A page reader gets `link "AI agent guide"`.

## Who gets it?
- Whoever gets the box, also on a page they may not edit; the guide lists what their account reaches. A visitor, a member without panel rights and `?edit=no` have neither box nor link in the source. Folded with the box, not printed.

## Which language is its name in?
- The panel's, through `pg_staff_lang()`, also on a page drawn in another language. The box's other labels follow the page's language there (seen on a German page with a Turkish panel).

## What keeps a theme off it?
- `all: initial !important`, then its own rules, each `!important`: a theme's link rules (padding, border, uppercase, an arrow after `target=_blank`) do not reach it. The picture is a data URL, since a site page may lack the icon font.

## What was wrong with the box's focus ring?
- The starter themes set `a:focus-visible` and `button:focus-visible` with `!important` in #222: not seen on the dark box. Every button of the box now has a 2 px #1976d2 ring drawn inside, as the box cuts off what stands out.

## How wide is the box, and who leaves room for it?
- 169 px on an older page, 175 px on one of the Page Design Studio, 124 px without edit access; at 390 px it stays one row.
- The "This record is not live" strip (`designer/record-view-staff-preview.md`) keeps 184 px free at its right. It was 9rem: 90 px on a theme with a 10 px root font, so the box lay over its links. A wider box needs a wider strip padding.

Tests: `tests/site_button_strip_test.php`, `tests/seo_score_contrast_test.php`.

Related: docs/memory/ui/site-button-box.md, docs/memory/api/agent-guide-panel-door.md
