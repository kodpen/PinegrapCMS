---
name: design-template-clinic
description: Clinic template 1.5.0 (clinic-2): home and the practice's own pages on the Clinic blocks, their motion, the theme check, what the editor lacks, tests
---

## Where does the Clinic template live?
- `includes/design_templates/pinegrap-clinic.php`, one file. Block family: [[designer-blocks-clinic]] (`clinic-1`, #8346). Map of places (1.4.0): [[design-template-clinic-places-map]]. Booking widget beside the request form: [[booking-templates]].

## How are the pages built since 1.5.0?
- Builders before `// ── Pages`: `$fx`, `$fade_in`, `$rise($stagger)`, `$on_load`, `$own_header()` (the page header fading in), `$block_header()` (the family's centred eyebrow, h2 and line), `$clinic_week()`, `$clinic_care()`, `$step_card()` (Steps: Numbered's card).
- `$clinic_week` draws the Doctors' Week from `$doctors[...]['week']` (M, A, B or '' per day, Monday to Saturday); each name links `#doctor-<key>` (with the doctors page's address on the home). `$clinic_care` draws the Care Guide; its third action opens `{{page:appointment}}`, the second calls the booking band's number.
- The rules ship through `pg_design_template_user_styles(array('locations-map', 'clinic-week', 'clinic-care'))`.

## What does each page hold?
- Home: split hero (body slides up on load, the picture zooms out, the hours card rises after it), four ways in, Care Guide, services, Doctors' Week (with All doctors), three Step Cards, testimonials then `google_reviews`, blog, booking band. The figures band left; the doctor cards moved to About only.
- Services: a section per service (`#service-<key>`, rows rise, the text column alternates sides from lg), fees on Services: Price List's structure in two lists (visits, tests), `#cl-fees`.
- Doctors: Doctors' Week (`#doctors-week`), then the profiles rising; the note is a `bg-primary-subtle` box.
- Check-ups: packages rise; Before Your Check-up is three Step Cards, then the FAQ (`cl-faq`).
- Patient guide: Care Guide (`#guide-where-to-go`) above the topics; the contents nav is sticky (`_fx` sticky, offset 24) and each topic fades in.
- Book an appointment: the form stands still; the boxes beside it rise in turn on load.
- Blocks reused: `clinic-week`, `clinic-care`, `steps-numbered`, `services-price-list`; none added.

## What did the theme check find?
- Owner's condition (2026-12-06): the three palettes (deep-teal, nordic, ocean) × the two looks (modern-soft, pill), light and dark, at 1440 and 390 px.
- How: `pg_design_template_preview_html()` from a scratch page (`data-bs-theme="dark"` for dark), Playwright measuring each text's contrast, overflow and console errors, reduced motion.
- Fixed: the day off (3.1:1, now `--bs-secondary-color`); the Homepage breadcrumb (`link-secondary`, 4.0:1 on the tinted header, now `link-body-emphasis`); the hero's outline button (4.1:1 with ocean on `bg-primary-subtle`, hero now `bg-body-tertiary`).
- Fixed too: `alert-info` (not the palette) on the doctors note and the New Account box of the appointment and conversation pages.
- Kept: e-mail inline colours, the dark footer, the Care Guide's danger and warning tones, the sample portraits (`placehold.co`, pictures the practice replaces).

## What could the editor not do?
- Bind the Doctors' Week to the Staff Directory: the table is sample rows the operator edits by hand.

## Which tests cover it?
- `tests/design_template_clinic_test.php`, `test_design_template_clinic_pages_on_clinic_blocks`: version, one h1, motion kept by `pg_fx_normalize()`, the `pg-clinic-` rules shipped, no fixed colour class on the six pages, the week's 7 heads, 4 rows, 24 cells and links, the guide's three levels and `tel:` links, the fees and the steps.

Related: docs/memory/designer/design-template-own-look.md, docs/memory/designer/design-template-refresh-rules.md
