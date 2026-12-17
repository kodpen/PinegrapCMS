---
name: volunteer-role-trainings
description: A volunteer role's "Trainings needed" are course ids; reads cut them to the courses that still exist, so a deleted course is asked of nobody (#16090)
module: volunteer_programmes
---

## What does a role's "Trainings needed" hold?

Course ids in `volunteer_programmes.roles` (`trainings` of each role key). The Set-up save keeps only courses that exist (`pg_volunteer_ids()` against `SELECT id FROM course`); with the courses tables missing, none are kept.

## What happens when a course is deleted after the save?

The stored role still names it, but every read cuts it away: `pg_volunteer_programme_get()` and `GET /volunteer/programmes` pass the roles through `pg_volunteer_roles_live($roles, pg_volunteer_course_ids())`. The fit check (`pg_volunteer_fit_reasons()`, reason `training`), sign-up choices, the waitlist pass, swaps and the unfilled call all read the programme there, so nobody is asked for a deleted course. The next Set-up save drops the id from the row.

## Which symptom did this fix?

Before #16090 a deleted course stayed a needed training: no volunteer could ever have completed it, so nobody fitted the role, and the Set-up select no longer showed the course, so staff saw no reason.

## Is anything left open?

The course Delete on the Courses screen (`pg_course_delete()`) does not warn that a volunteer role needs the course; left, as the read-side fix already stops the harm.
