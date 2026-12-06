---
name: design-template-charity-theme
description: Charity template 1.1.1 (charity-1): what was fixed so its pages follow the palette and the look, what keeps a fixed colour and why, what was opened on a sandbox, the tests
---

## What was fixed?
- 47 buttons lost `rounded-pill` (header Volunteer and Donate, donate band, hero, strips, cause filter chips, campaign and event buttons, the `$submit` default and form Send buttons, account, staff and inbox buttons, comment Send, Edit, the AI summary): the look gives the corner, so Modern Soft and Pill now differ. Badges keep their pill.
- Sample portraits (`$member_portrait`, account.php) went from the Emerald palette's green `d1fae5/047857` to the neutral `f1f5f9/334155`: under Rosewood they stood out.
- The page header's breadcrumb Homepage link was `link-secondary`, now `link-body-emphasis`, as in the other polished templates.

## What keeps a fixed colour, and why?
- The comment threads' rating stars keep `text-warning`, as in the other templates. The e-mails keep their inline green: a mail client reads no theme.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-charity&page=<key>&look=<look>&palette=<palette>&still=1`, dark by `data-bs-theme` on `<html>`, reduced motion: home, about, our_work, impact, transparency, faq, campaigns, events, volunteer, volunteer_shifts, contact, blog, newsletter, privacy, search.
- Each in rosewood, deep-teal, emerald × modern-soft, pill × light, dark at 1440 and 390 px, scanned with `pg_contrast.js` for text under its minimum, sideways scroll, PHP messages and script errors: none.
- `donate` cannot be drawn by the preview (404).
- 1.2.0 (charity-2, #14184): home, campaigns, our_work, about, impact, transparency, events, volunteer, volunteer_shifts again in the same 12 pairs at 1440 and 390 px (216 loads): no text under its minimum, no sideways scroll, no PHP message or script error; no fixed colour to fix. `donate` and `campaign` still answer 404.

## Which tests cover it?
- `test_charity_assembly_follows_the_theme` in `tests/design_template_charity_assembly_test.php`.

Related: docs/memory/designer/design-template-charity.md, docs/memory/designer/design-template-theme-colours.md
