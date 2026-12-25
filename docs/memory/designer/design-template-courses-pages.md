---
name: design-template-courses-pages
description: Online Courses template 1.3.0 (courses-2): the home on the Classroom Hero, the course pages on the Syllabus block, motion on the signature pages, what stayed, the theme check, the test
---

## What does the home open on since 1.3.0?
- `$classroom_hero` (`pages_public.php`, label "Online Courses Hero"): the `courses-hero` block's structure on the section that keeps `pco-hero` (the wash). Words rise on load; Browse courses and Watch a free lesson (the first lesson of `web`).
- Beside them the web course's third lesson as a student sees it: picture, play button (`pg-courses-play`), "Lesson 3 of 4 · <course>", a watched bar named "Lesson watched", minutes left, "Up next" with the next lesson and the locked project. The card fades in after the words.
- The old hero (a plain picture) is gone; the figures, courses, subjects, how it works, instructors, students' words, Google reviews and posts stay.

## What does a course page hold?
- Its page header, then the `courses-syllabus` structure (label "Online Courses (Syllabus)"): What you will learn, the Curriculum header, an `ol` of module cards (`pg-courses-module`, number `pg-courses-num`, "N lessons · M min"), each lesson a play icon and "Free preview" badge on the first (linked), a lock on the rest, its text and length; the project (`$c['assignment']`) closes the last module. The separate "Your project" box was folded into it. The instructor follows.
- Beside it the enrol card (`pg-courses-enrol`, sticky from 992 px): the `buy_<key>` widget with the price ([[design-template-courses-shop]]), "This course includes" (lessons, length, project, questions, any device), Watch the free lesson, Request enrolment (`?course=`), Already enrolled? Open the classroom.

## Where is the motion?
- `$fx`, `$rise` (slide-up on view, stagger 120), `$fade_in` in `pages_public.php`, as in Cafe ([[design-template-cafe-pages]]). Home: hero on load, headings fade, card rows and the steps rise. Courses: each subject's row rises. Course page: headings fade, modules rise. Instructors, pricing: the cards rise. About: the picture fades, the promises rise. FAQ stays still.

## What stayed?
- Enrolment, the course products granting their folders, lessons, the members' library and assignments: every widget, link and anchor (`#curriculum`, `#instructor-<key>`, `#subject-<key>`). Installed designs are unchanged. Block rules ship through `pg_design_template_user_styles(array('courses-hero', 'courses-syllabus'), $courses_css)`. No block was added; `style_designer_blocks_courses.js` is unchanged.

## What was opened?
- Sandbox `design_preview.php?template=pinegrap-courses&page=<key>&look=<look>&palette=<palette>`: home, courses, course_web, course_ux, instructors, pricing, about in royal, deep-teal, ocean × modern-soft, pill × light, dark (forced `data-bs-theme`) × 1440, 390 px: 168 loads, reduced motion, `pg_contrast.js` over `main`. No text under its minimum, no sideways scroll, no PHP warning, no page error; no fixed colour needed a fix.

## Which test covers it?
- `test_courses_pages_on_the_courses_blocks` (`tests/design_template_courses_test.php`); the assembly test pins 1.3.0 and that every `pg-courses-` class's rule ships.

## Which words do the question button and the assignment status use? (1.4.1)
- "Send question" and "Sent": the shared Ask ("İste") and Submitted ("Gönderilme", a column of dates) are the panel's. Test: `test_courses_question_button_and_status_words`.
- "What the status means" on My Assignments takes its words from `$assignment_statuses`, as the badges do (1.4.12).

## How wide are the figures? (1.4.2)
- `$figure_row($class, $md)`: four in a row on the home page, two by two (`$md` 6) on About, where the row has half the page and "12,000+" ran out of a quarter of it. Test: `test_courses_about_figures_stand_two_by_two`.

Related: docs/memory/designer/design-template-courses.md, docs/memory/designer/designer-blocks-courses.md, docs/memory/designer/design-template-courses-theme.md
