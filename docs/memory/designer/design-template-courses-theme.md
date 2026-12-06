---
name: design-template-courses-theme
description: Online Courses template 1.2.1 (courses-1): what was fixed so its pages follow the palette and the look, what keeps a fixed colour and why, what was opened on a sandbox, the tests
---

## What was fixed?
- The subject badges were `bg-success-subtle` (Data & Analytics) and `bg-danger-subtle` (Design): green and red in every palette. Each subject now carries its badge classes (`badge` in `$subjects`, `parts.php`): Web Development `bg-primary-subtle text-primary-emphasis`, Data & Analytics `bg-secondary-subtle text-secondary-emphasis`, Design `bg-body-secondary text-body-emphasis`; the level badge stays `bg-body … border`.
- "Free preview" (the course page's curriculum and the lesson sidebar) was `text-bg-success`; now `bg-primary-subtle text-primary-emphasis`.
- Three small buttons (the comment form's Send, the AI summary's two) lost `rounded-pill`: the look gives the corner. Badges keep their pill.
- Sample portraits went from green `dcfce7/166534` to the neutral `f1f5f9/334155`.

## What keeps a fixed colour, and why?
- "Mark as done" (`btn-success`) is the member blocks' button ([[design-template-courses-blocks]]), left as the Courses family draws it. The Google rating stars keep `text-warning`, with the rating in words. The e-mail pages keep their inline teal: a mail client reads no theme.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-courses&page=<key>&look=<look>&palette=<palette>`, dark by `data-bs-theme` and `prefers-color-scheme`, reduced motion.
- Pages: home, courses, course_web, instructors, pricing, about, faq, lesson_web_1, enrolment, contact, blog, and (with the preview's public-only filter lifted locally) learn_web, lesson_web_2, my_courses, library, my_assignments.
- Each in royal, deep-teal, ocean × modern-soft, pill × light, dark at 1440 and 390 px, scanned with `pg_contrast.js`: no text under its minimum, no sideways scroll, no PHP warning, no page error.
- The preview's course page shows the shop buy widget's sample three times (its loop sample); not changed here.

## Which tests cover it?
- `test_courses_follow_the_theme` in `tests/design_template_courses_test.php`; the assembly test pins the version at 1.2.1 or later.

Related: docs/memory/designer/design-template-courses.md, docs/memory/designer/design-template-theme-colours.md
