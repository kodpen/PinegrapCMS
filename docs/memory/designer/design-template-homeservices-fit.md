---
name: design-template-homeservices-fit
description: Home Services browser fixes: the header opens out at 1200 px, price tables' scroll boxes, the text colour of dark tertiary bands, the Google reviews' place on Customer Reviews
---

## Why does the header open out at 1200 px?
- `navbar-expand-xl` (it was `-lg`): the brand, six Turkish links ("Hizmet Bölgeleri", "Müşteri Yorumları" …) and two buttons need about 1,280 px; from 992 to 1,399 px the bar overflowed its container and the page scrolled sideways (by 330 px at 1,009 px).
- From 1,200 to 1,399 px Get an Estimate is left out of the open bar (`d-xl-none d-xxl-inline-block`); it stays in the collapsed menu and returns from 1,400 px. Checked at 1,200 px with the looks modern-sharp, playful, luxe and bold (PR #8826).

## Why is a price table's scroll box positioned?
- The last column's heading is a `visually-hidden` span (`position:absolute`). In a `table-responsive` that is not positioned its containing block lies outside the scroll box, so the box does not clip it: the Prices page was 660 px wide at 375 px.
- `table-responsive position-relative` keeps it inside. The panel met the same trap ([[erp-bank-statement-matching]]); a block with hidden column headings in a scroll box can meet it too.

## Why do dark tertiary bands change the text colour?
- A palette's dark text colour (`--pg-primary-fg`, used by `text-primary`, `link-primary` and `btn-outline-primary`) is made for the page background; on `bg-body-tertiary` (#2b3035) Steel's #7f93a4 gives 4.2:1 (4.85:1 on the page).
- Small text there failed: the account bar's emergency number and the login region's sign-up button, the page headers' Home link (`link-secondary`, 4.3:1), the eyebrows of the grey sections.
- The template's User Styles mix the colour 10% darker (light) or 15% lighter (dark) on the band, like the other ferry to photo templates: [[design-template-page-fit]]. The first fix, `--bs-primary-text-emphasis`, gave 3.85:1 with Midnight and was replaced.
- Measured by setting `data-bs-theme` on the page with transitions off: a hidden browser pane does not run transitions, so a colour read right after the switch is still the old one.

## Where do the Google reviews stand on Customer Reviews?
- In the Testimonials section, under the site's own reviews (2.2.1). They had a section of their own, and the widget prints nothing until Google Reviews is set up, so a new site showed an empty band there (PR #17768).
- Test: `test_homeservices_assembly_google_reviews_leave_no_empty_band`.

## How is it tested?
- `test_homeservices_assembly_header_tables_and_dark_bands` (`tests/design_template_homeservices_assembly_test.php`).

Related: [[design-template-homeservices-pages]], [[design-colour-mode]]
