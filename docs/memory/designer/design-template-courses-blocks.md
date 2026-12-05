---
name: design-template-courses-blocks
description: The Online Courses template's course blocks (TR3): progress, lessons, Mark as done and My courses on its classroom, lesson and My Courses pages; Courses switched on; no course row made
---

## Which pages carry which block? (1.2.0, TR3, #13402)
- `learn.php` draws the palette's Courses blocks (`designer-blocks-course.md`) with their structure and `data-pg-course*` marks: the classroom has "Your progress" and "Your lessons" (states, Continue) above the project card; every lesson but the free preview has "Mark as done" under its text and a small bar in its sidebar; My Courses has "Your courses" above "All courses".
- The free preview sits in `public`, outside the course's folder, so it is no lesson of the course and gets no block.
- The static lesson list by module stays beside them: the blocks stay hidden while Courses is off, for a visitor and until the course is set up on the Courses screen (folder, classroom page, lessons 2 to n).
- `features`: forms, commerce, courses. Publish makes no course row: the pages have no ids while the set-up runs (it runs before the save), so the operator sets each course up on the Courses screen. My Courses shows "You have no courses yet." to a member until then.

## Which test covers it?
- `tests/design_template_courses_test.php` `test_courses_course_blocks_on_course_pages`: the blocks per page, each root a hidden `section` without a `d-*` class holding the marks `pg_course.js` fills; none on the preview, the library or a public page. The assembly test pins `features`.

Related: docs/memory/designer/design-template-courses.md, docs/memory/designer/designer-blocks-course.md, docs/memory/commerce/course-blocks.md, docs/memory/designer/design-template-features.md
