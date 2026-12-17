---
name: courses-admin-hunt
description: Bug hunt of the courses' admin side (#16086): files read, a folder no longer private kept in the editor, a deleted course left as a volunteer training (#16090)
module: courses_admin
---

## Which files did the hunt read?
- `edit_course.php`, `view_courses.php`, `includes/fn/courses_admin.php`, and in `includes/fn/courses.php` and `course_certificate.php` what the screens call (lesson delete, page taken, code, lookup); the Features card's switch save; the menu row in `output.php`. The student side is `course-student-hunt.md`.

## What did it fix?
- A course whose folder's access was changed from private lost its folder in the editor: the select offers only private folders, so it showed "Choose a folder", "Add lesson" offered no page and every save was refused. Now the stored folder stays on offer as "<name> (not private)" (`pg_course_folder_choices()`, test in `tests/courses_admin_test.php`); the summary still names "Its folder is not private" (`course-screen.md`).

## What was left?
- #16090: deleting a course leaves its id in a volunteer role's "Trainings needed"; no volunteer can fit the role until the programme is saved again. Outside this area (volunteers).

## What was read clean?
- Both screens: `validate_area_access($user, 'manager')`, the switch and table checks; every write (save, delete, Reset progress) checks the token first; every printed value goes through `h()`; every text through `lang()`.
- Save: one value per row in each parallel list; a page twice, days out of range, a quiz without a score refused; another course's page refused and named; a lesson removed or given another page deleted with its done rows before the rows are written (the page key is unique); kept lessons keep their id, so moves keep the members' progress.
- Delete: progress, lessons, course in that order, each stopping the next on failure; asked first. Reset progress deletes the member's rows of that course only.
- Learners: grants on the folder or a parent, the counted lessons only, the enrolment day read as the member side reads it; the CSV through `csv_cell()`.
- Certificate: the code is course, member and completion moment signed, so a reset or a second completion gives a new code and the old one stops checking; the check address is built from the site's own host.
