---
name: course-plain-pages
description: Where the standard "Mark as done" button of a lesson page without a course block comes from, and the standard lesson list and progress of a plain classroom; who gets them, what they cost
module: course_blocks
---

## Must a lesson page hold the "Mark as done" block?
- No. A lesson page whose drawn HTML holds no `data-pg-course="done"` gets the standard block at the end of its content, and a classroom page with no course block at all gets the standard lesson list and, below it, the progress line (#20940). Before, a course on plain pages was "Working" on the Courses screen and no learner could finish its first lesson.
- The stored page is not changed. The block of the palette is still the way to put the button or the list in another place, or to change its look.
- The progress line comes with the list because only a "Course progress" block carries the link to the certificate; without it a member of a plain course finished and never met the certificate.
- Architect (2026-12-25, issue #20940): the press of "Mark as done" stays the only done mark; opening a page finishes nothing.

## Who adds it, and where?
- `pg_course_gate()` remembers the page's part of a course (`pg_course_page_part()`: `lesson`, `classroom`) after it let the member in, and the tail of `get_page.php` calls `pg_course_standard_blocks()` (`includes/fn/course_blocks.php`) only when there is one.
- The whole drawn page is judged, so a block in a shared region, a page region or a widget is never doubled. Comments, scripts and `<template>`s do not count.
- Place: the end of the last `<main>`, else before the page's `<footer>`, else before `</body>`; inside a `container` when the place is not one. Bootstrap classes of the site, texts through `lang()`.
- Markup is the palette block's (`style_designer_blocks_course.js`), so `pg_course.js` fills it from `course_action.php`: same press, same refusals, same row; a quiz lesson names its quiz.
- The wrappers are `<div class="my-4">`, not `<section>`: older site themes pad every `<section>` widely. The older starter themes (`theme-foundrygreen.css` and its siblings) also set `.progress` to `height: auto`, which hides an empty bar, so the standard bar states its height; the palette's "Course progress" block does not, and its bar is not seen on those themes.
- The three functions are listed in `bs6_site_functions()` (`tools/bs6_rules.php`): their markup is Bootstrap 5.
- The same call gives `pg_course.js` to a page whose block came from a region drawn after `get_page_content.php` looked for one.

## Who gets nothing?
- A visitor, a member without the folder, a page that is no lesson and no classroom, a page that left the course's folder, a site with "Courses" off, an e-mail, a PDF or feed, a page's edit view. The page is marked `pg_page_cache_personal('course_blocks')`, so no shared copy holds the button.
- Cost: a page outside the gate's first test (not private, or nobody signed in, or "Courses" off) runs no query and loads no file for this. On a private page the classroom is asked in the lesson's own query.

Related: docs/memory/commerce/course-gate.md, docs/memory/commerce/course-blocks.md, docs/memory/commerce/course-screen.md
