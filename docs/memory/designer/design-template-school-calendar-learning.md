---
name: design-template-school-calendar-learning
description: Private School 2.1.0 (TR42): school calendar with a page per date, home learning on the course blocks in a learning folder, accessibility statement, features
---

## What did TR42 add? (2.1.0, #13504)
- `features`: forms, calendars, courses ([[design-template-features]]). Publish makes no course row.
- `calendar` (public, events.php): the `school_calendar` widget (`calendar_view`, monthly, week from Monday, every calendar of the site) opening `calendar_date` (`calendar_event_view`). The dates are events under Calendars in the control panel, four samples to begin with ([[design-template-music-school-museum-features]]); the events collection stays as it was.
- `accessibility` (public, standard.php): sample statement with a note to check it, WCAG 2.2 AA as the aim, what works, known gaps, other formats, how to report a barrier; links the contact page.
- Home learning (learning.php): the course Reading at Home, its classroom `learning` and lessons `learning_choose`, `learning_aloud`, `learning_talk` in the new private folder `learning`; `my_learning` in `registration`.

## How do the course blocks show?
- Drawn with the palette's structure and `data-pg-course*` marks ([[designer-blocks-course]]): progress and lessons on the classroom, Mark as done on each lesson, My courses on `my_learning`. Each root is a hidden `section` with no `d-*` class.
- They stay hidden until the school sets the course up on the Courses screen (the learning folder, `learning` as classroom, the three lessons) and grants the folder to a family's account. Until then the pages read as plain pages.

## Where are they linked?
- Footer: School Calendar under Events, Home Learning under For Parents, Accessibility Statement under The School. Account menu: My Learning, School Calendar. The events page, the school year section's foot and the help center link the calendar.
- New pages move on view through `_fx` (fade, slide-up stagger); no script of the template.

## Tests?
- `tests/design_template_school_learning_test.php`: the part's pages and folders, each page's blocks (hidden, no display utility, marks), no block elsewhere, the calendar widgets, motion, footer and account links, Turkish. The assembly test pins `features`, the `learning` folder and the version.

Related: docs/memory/designer/design-template-school.md, docs/memory/designer/design-template-courses-blocks.md, docs/memory/commerce/course-blocks.md
