---
name: site-contrast-theme
description: A visitor's page in a Windows contrast theme (forced colours), pg_design_contrast_style(): ticked boxes, chosen tabs, booking calendar days, cookie switches, closed product options
module: design_themes, product_attribute_choice
---

## What was wrong?
- A contrast theme drops every fill. Bootstrap 5 draws a ticked box or radio as a white picture on a fill, so on a light contrast theme it looked empty: at the checkout the newsletter consent was ticked and nobody could see it, nor which shipping method was chosen (#24238).
- The cookie notice's Statistics and Marketing switches were not drawn at all; the booking calendar did not show the chosen day, and its month arrow was black on black.

## Where are the rules?
- `pg_design_contrast_style()` (`includes/fn/design_themes.php`): a `<style id="pg-contrast">` of one `@media (forced-colors: active)` block that `get_page_content.php` prints beside the print stylesheet, on every page but an e-mail. Printed in the page because no stylesheet reaches every kind of design (`site-printed-pages.md`).
- Boxes, radios and switches of `.form-check-input` become the browser's own (`appearance: auto`). Chosen tabs, buttons, list rows and page numbers take Highlight. Close and menu pictures are masks in ButtonText; the accordion's chevron is in `themes/bridge.css` (a panel PHP file naming its class fails `tests/bs6_switch_test.php`).
- `pg_datetime_site.css`: chosen day Highlight, closed day struck through, today outlined. `pg_consent.css`: the cookie switches. `pg_product_attribute_option_styles()`: the line over a closed option.

## What is not reached?
- A tick or chosen state that a site's own stylesheet draws on other classes than Bootstrap's.

Related: docs/memory/ui/panel-forced-colors.md, docs/memory/ui/colours-not-told-apart-hunt.md
