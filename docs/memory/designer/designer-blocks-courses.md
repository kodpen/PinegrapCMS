---
name: designer-blocks-courses
description: The Online Courses block family (courses- prefix, own palette group "Online Courses"): classroom hero, syllabus with enrol card; general blocks placed instead; rules, test
---

## Where does it live?
- `assets/js/style_designer_blocks_courses.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `courses-`, palette group "Online Courses" (`bi-mortarboard`). Built in the Online Courses template's polishing round (`plans/design-template-own-looks-order.md`, `courses-1`, PR #14066); usable by any online school. The template places both since 1.3.0 (`courses-2`): the hero on its home, the syllabus on each course page ([[design-template-courses-pages]]).
- It is not the `course-` family (`style_designer_blocks_course.js`, group "Courses"): those are the member's progress, lessons, Mark as done and My courses, filled from the member's data ([[designer-blocks-course]]). This family holds plain palette blocks with sample content.

## Which blocks does it hold?
- `courses-hero` (Online Courses: Classroom Hero): eyebrow, `h1`, lead, Browse courses (`btn-primary`) and Watch a free lesson (`btn-secondary`: the outline was 3.29:1 in dark mode), three facts.
- Beside it a lesson card: the video's picture (`ratio ratio-16x9`) with a round play button (`pg-courses-play`, `aria-hidden`), "Lesson 3 of 12", the lesson's `h2`, a watched bar (`progress` named "Lesson watched", fill `w-50`, `pg-progress-12` for the older themes, [[designer-blocks-course]]; a hero placed before #21273 is placed again to get it), what is left (`pg-courses-time`), "Up next" with two lessons (play or lock icon, length). The text rises on load, the card fades in after.
- `courses-syllabus` (Online Courses: Syllabus): eyebrow "Curriculum", `h2`, a line; an `ol` of three modules (`pg-courses-module`: number square `pg-courses-num`, `h3`, lessons and minutes), each lesson a play icon and a "Free preview" badge (`bg-primary-subtle text-primary-emphasis`) on the first, a lock on the rest, its length; the project as the last line.
- Beside it the enrol card (`pg-courses-enrol`, sticky from 992 px): price, one line, `h3` "This course includes" with five icon lines, Enrol now (`btn-primary`) and Watch the free lesson (`btn-secondary`). The modules rise on view (stagger 120).

## Why are these not reused blocks?
- The hero is not `hero-split` or `school-hero`: its picture is a lesson in progress (play button, watched bar, up next). The syllabus is not `timeline-*`, `travel-itinerary` or `conference-agenda`: lessons grouped in modules with lengths and locks, beside an enrol card.

## Which general blocks does a course site place instead?
- Course cards `services-image-cards`; subjects `features-grid`; from the first lesson to the project `steps-numbered`; instructors `team-grid` / `team-profiles`; plans `pricing-tiers`; students' words `testimonial-grid`; figures `stats-counter`; questions `faq-accordion`; call band `cta-simple`. None was extended.

## How is it tested?
- `tests/designer_blocks_courses_test.php` runs the file through `tests/helpers/designer_family_run.php`: own group, one `h2` a block, no fixed colour, `rounded-pill`, `pco-` or `course-` class, `{var}` filled, no year or month, entrances kept by `_sdFxNormalize()`; the hero's `h1` then `h2`, its bar and play button; three modules, one free preview, four locked lessons; the rules through `_pg_designer_block_css_parse()`, theme variables only.
- On the sandbox (courses-1) both blocks were drawn inside the template's preview in royal, deep-teal and ocean, modern-soft and pill, light and dark, at 1440 and 390 px; `pg_contrast.js` found no text under its minimum.

Related: docs/memory/designer/design-template-own-look.md, docs/memory/designer/design-template-courses.md, docs/memory/designer/designer-blocks-general.md
