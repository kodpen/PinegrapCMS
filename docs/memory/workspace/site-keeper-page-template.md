---
name: site-keeper-page-template
description: The Site keeper makes a new page as a copy of one template page a person names (site_keeper_page.php): which page may be one, one a run, the save, Undo
---

## May the Site keeper make a new page?
- Architect (2026-12-28): yes, as a copy of one template page, into one folder. Both are named in the permission by a person who may design pages; the keeper gets that one making and no role. The template itself is never changed.
- On the step "Permission" the group "New pages" has "Template page" and "Folder" for each duty that makes pages. "None: it makes no new pages" is the first choice: the area goes down to reading. The folder left at "The template page's folder" is kept as that folder's number.
- `ws_keeper_page_chosen()` checks both at the press of "Allow and start" and proposes the plan anew, so the mark covers them. An assistant's answer names neither: `ws_keeper_page_carried()` puts back what a person named before, whatever the new plan says.
- Another template or another folder is a difference that is asked again. Who may not design pages leaves both as they stood (`ws_keeper_plan_cut_new()`).

## Which page may be a template?
- `ws_keeper_page_template_why()`: on the site, of the type standard, with a visual design; no legal page and no step of an order by its name, its title, the site's settings or a widget it shows; no form and no part for members; no script, frame or PHP of its own; nothing unread. Shared components are read too, nested ones included.
- `ws_keeper_page_widgets()` is a list of what is allowed: a new kind of widget makes a page no template until it is added there. A form in the footer counts, a search box by address does not.
- Counted over the 56 shipped templates (2026-12-28): each has pages that may be one, mostly About, Services, Questions and Home. (confirmed 1, 2026-12-28)

## When is it asked?
- At the choice, before a word is written (`ws_assist_pn_tool_run()`), and in `ws_change_write_page_new()` as the page is made, whoever makes it: the run itself or a person who presses its card. Each time everything is read anew (`ws_keeper_page_why()`): the permission as it stands, the template, the folder, the title.
- Architect (2026-12-28): the right to design pages is held at "Allow and start" and at "Add to the permission"; after that the stored permission alone counts, as for "Mend the pages". The keeper goes on when the giver loses it.
- One new page a run; one that was undone counts, a proposal that was not applied does not. The run's log says "No new page was made" with the reason.
- The template of any duty is in "never" of every job of the keeper, so no duty changes it.

## Who is told of a permission that needs a look?
- `ws_keeper_watch_mail()` (`site_keeper_watch.php`, from the general job's look): one mail to the administrators, once for each matter of a permission's revision (`ws_site_keeper_told`): a giver of `page_design`, `page_new` or a template who may not design pages now or whose account is closed; a template or a folder that can be used no more. One that could not be handed over goes again after an hour.

## How is it saved without a designer's right?
- `ws_assist_pn_allowed()` answers the keeper by its permission. `pg_designer_new_page_let()` lets one new draft through `pg_designer_save_page()`, exactly the one just built, and is taken back in the same step. Nothing else of the designer is open to it.
- The address is made from the title; one the assistant names is dropped.
- A refused field (a picture that is not there) leaves no half of a page among the proposals, for a person's job too: before, a job that applies its own changes made the page without it.

## What about Undo?
- It goes to the Recycle Bin as a page made by a job does (`workspace-undo-made-record.md`). A page a person saved, changed or published since is left alone: `ws_keeper_page_touched()` is asked before its publication is taken back.
- Undone in two runs, the kind is paused in that duty (`site_keeper_lesson.php`).
