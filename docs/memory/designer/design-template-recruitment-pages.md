---
name: design-template-recruitment-pages
description: Recruitment Agency 2.0.0 (recruitment-2): home, jobs and employers drawn on the Recruitment blocks, the job lists' cards, the salary guide data, motion, initials badges, sandbox check
---

## What does 2.0.0 draw?
- Home: Job Search Hero (`$search_hero`: a GET form to `{{page:jobs}}` sending `query`, the list's search, and `city`, its filter; the six sectors as pills; the featured jobs, `home_jobs`, in the hero's compact cards beside it), the figures strip, the sector index (heading sticky from lg, a row a sector), the Salary Guide, the two sides (candidates, employers on `bg-primary-subtle`), testimonials, Career Advice. The Why Us tiles left the home (they stay on About).
- Jobs: the Job Board (contract types as pills in a `nav` named "Contract type", sector and city filter rows, the list, the open application line). No filter is marked current: the page is static and the address decides.
- Employers: page header with Hire Staff and the phone, services, the steps as numbered cards (Steps (Numbered)), figures, the Salary Guide with employer words ("Salary benchmarks"), employer testimonials, the ask band.
- Job record page: the article rises and the apply card slides in on load.

## Where do the pieces come from?
- `parts.php` "The Recruitment blocks": `$fx`, `$rise`, `$fade_in`, `$header_in`, `$rc_block_icon`, `$rc_pay`, `$rc_scale`, `$salary_guide($id, $words, $button, $href)`; `$job_card` is the Job Board's card (every list), `$hero_job_card` the hero's (`home_jobs` only).
- Each job has `pay` (low and high per currency); `salary` is written from it. The guide's six rows are `$salary_guide_jobs`; a row lights the steps of USD 500 each from the low to the high pay (`text-bg-primary`, not `bg-primary`: the theme-colour test refuses the latter).
- Blocks reused: `recruitment-search`, `recruitment-board`, `recruitment-salaries` (rules through `pg_design_template_user_styles()`), `steps-numbered`. Blocks added: none.

## How does it move?
- Hero words rise, the search fades, the pills and the job stack follow on load; figures count up (`count`); the sector rows, cards and testimonials rise on view; the two sides slide in from their own side; headers fade in. Every rebuilt page has at least three effects.

## What fixed colour was fixed?
- The consultant and testimonial portraits were placehold.co pictures in fixed emerald colours, green under Royal and Clay Sky. They are now an initials badge (`$initials_badge`, `bg-primary-subtle text-primary-emphasis`, `prc-initials` / `prc-initials-lg`). `$portrait` stays for the record data of the account pages (staff photo samples).

## What did the sandbox show?
- Emerald, Clay Sky and Royal with Modern Soft and Pill, light and dark, at 1440 and 390 px: no sideways scroll, no PHP notice, one h1, no text under 4.5:1 (3:1 large) on home, jobs, employers, about and team.
- A text colour from `color-mix()` reads as `color(srgb 0..1)` in `getComputedStyle`: a contrast script that parses it as 0..255 reports false failures (1.57:1).

## How is it tested?
- `test_recruitment_assembly_pages_on_recruitment_blocks`: version, shipped block rules, labels of the blocks per page, `_fx` kept by `pg_fx_normalize()`, one h1, at least three effects, the guide's rows and steps.
- `test_recruitment_public_links_choose`: the home search's action, names and city options, the sector pills. The no-dates test leaves out `pay` (amounts such as 2000).

Related: [[design-template-recruitment]], [[designer-blocks-recruitment]]
