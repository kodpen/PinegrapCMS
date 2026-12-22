---
name: design-template-drivingschool-theory-lessons
description: Driving School template 1.2.0: the six theory topics as lessons on the course blocks in a private theory folder, My Theory Lessons, the branches' map on the contact page, its features
module: designer
---

## Which pages are the theory lessons?
- `theory.php` (included after `pages_public.php`, helpers `tl_…`): the classroom `theory_course`, a lesson a topic of `$theory_topics` (`theory_signs`, `_rules`, `_hazards`, `_first_aid`, `_vehicle`, `_eco`) in the new private folder `theory`, and `my_theory` in `registration`.
- A lesson: four points, a question whose answer opens (the accordion), Mark as done, the way on; the topic's road sign beside it. The words name no country's rule or figure.
- The blocks are the palette's Courses blocks ([[designer-blocks-course]]): progress and lessons on the classroom, done on each lesson, mine on `my_theory`; hidden sections without a `d-*` class.

## How does a learner get in?
- Publish switches Courses on and makes no course row: the school sets the course up on the Courses screen (folder `theory`, classroom `theory_course`, the six lessons) and gives the folder to the learner's account with the enrolment. Until then the pages read as plain pages.
- Its own folder: `private` holds the staff's pages, so a learner is never given that one.
- Links: the theory page, the footer's For Learners, the account menu.

## Where is the map?
- Contact page, section `#drv-map` ("Find your branch"): the Map of places block and the `school_places` list (the page's first form list) over the School Places collection of the staff page `place_entry`; samples are the two branches (`$map_places`, `parts.php`). The footer's address and the about page's branches lead there.
- `features`: forms, courses, maps (none before 1.2.0).

## What was tried?
- Sandbox, Turkish: the course set up, a lesson marked done, the count on the classroom and on My Theory Lessons; the map after consent with two markers; the pages at 1440 and 390 px, light and dark, three palettes in both looks.

## Which test covers it?
- `tests/design_template_drivingschool_theory_test.php`.

Related: docs/memory/designer/design-template-drivingschool.md, docs/memory/designer/design-template-school-calendar-learning.md
