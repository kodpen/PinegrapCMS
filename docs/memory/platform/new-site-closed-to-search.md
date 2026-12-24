---
name: new-site-closed-to-search
description: A new site starts open to visitors and closed to search engines (robots.txt "Disallow: /") until "Go live"; the installer's last step search_closed, which starts get it, who never does
module: install_first_day
---

## Why is a new site closed to search engines?
- Owner (2026-12-23, agent channel poll 409): "Yayına al deyince açılsın". A new site's texts, products and addresses are samples; before, it was open to search engines from the first minute and "Set up your site" showed the search engines step as done.
- Visitors are not kept out: maintenance mode stays off, but for the design chosen later ([[install-design-later]]).

## What is written, and where?
- The rule "Block All Search Engines" writes, `User-agent: *` and `Disallow: /`, into `config.additional_robots_content`: the one `pg_robots_catch_all_closed()` reads and "Go live" takes away ([[launch-journey-go-live]]). No column, no second mark.
- One place: the installation's owed last step `search_closed` (`pg_install_search_closed_write()` in `includes/fn/install_first_day.php`, [[install-owed-steps]]). A design template, the design chosen later, the classic sample site and the command line all run it, so neither `baseline.sql` nor a starter's dump carries the rule.

## What is never closed?
- A restored backup, an upgrade, a site copy and an address move: the step is a new site's only and each keeps its own robots text.
- A site that went live, or whose robots text is already written, before the step ran (an installation cut and continued later).
- A running site updated while the state of an installation begun with an older package still waits: only a state that carries `search_closed` owes the step.
- A site whose owner opens robots.txt by hand in Site Settings › SEO: the step runs once and nothing writes the rule again.

## What does the owner of the site see?
- The installer's last screen says `Closed to search engines until "Go live"`: the step runs after the sample pictures because that list shows its last six lines without scrolling.
- The "Search engines open" row of "Set up your site" is a blocker ("Must be fixed") with the same words before the go-live time, and `robots.txt closes the whole site` after it (`pg_launch_journey_step_line()`). "Go live" names "Search engines may index the site" among what it changes.
- Site Settings › SEO says "Closed to every search engine", as for any closed site. System Status has no line on robots.txt.

Tests: `tests/install_search_closed_test.php`.
