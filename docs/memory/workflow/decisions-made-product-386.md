---
name: decisions-made-product-386
description: Decisions made, product part 386 (2026-12-25, architect): the update package's size, a restore on a full disk, a return invoice in profit, the units a cancelled order puts back
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-385.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## How large may the update package be?
- Measured with the updater of 2026.4.10 at 128M (confirmed 1, 2026-12-25): no download of 120 failed at 64.0 MB, 5 at 65 MB, 12 at 66 MB; 64M fails at 68.4 MB, 256M passes. The package grew from 55.1 to 68.1 MB between 21 and 25 December.
- It held: languages 13.0 MB (about 3.2 each), `includes/fn` 10.1, `assets/js` 9.0, design templates 6.4, Workspace 4.6, the PDF library 4.0, fonts 3.2; sources whose built file is also in it 4.5, source maps 0.9.
- Rule: the sources with a built twin and the source maps go out once their readers are checked (development mode keeps working); a tighter packing is tried, unpacked by 2026.4.10 itself. At 60 MB or less, 300 downloads at 128M prove the limit and the release check (`release-packages.yml`) refuses a bigger package. Above it the question comes back to the architect.
- 2026.4.10 has no upload by hand. Two ways by hand, both walked: the new `download_assistant.php` copied over the old one and opened (with a sandbox's keys; the real keys not tried); the package unpacked over the site, then `pinegrap/install/` opened.
- A slow line: the 120 s of 2026.4.10 need 4.6 Mbit/s for 68 MB; a web server that gives up after 60 s needs about 9.1.
- After the release, a plan: a site's update carries its own languages only.

## What does a restore do when the disk fills? (holds the release)
- Everything that can fail happens before the swap; the swap is renames; the old tables and files are dropped last. A stop before the swap names the megabytes missing.
- No mixed site is served: 503 from the first rename until tables and files are both in place; "Try again" resumes.
- "Complete" is said only after a count, by the reader the cut-off backup's fix brings (#21036, which lands first). Room is measured with a margin.
- No second way for tight disks before the release. Release notes: a restore over a standing site needs free room for a second set of its files.

## What does a return invoice do to profit? (#21061)
- It lowers revenue on the Profit card and in Profitability, without tax; a cancelled one stops counting.
- A refund and a return invoice of the same money count once: by their link, else the larger. The basis line says which. Stored profits are reworked by a mark.
- The worker first tries whether returned units lower the cost, and mends it in the same PR.

## Which units does a cancelled order put back? (#21063)
- Owner decision `decisions-made-product-141.md` read by its purpose: units not sent go back by default on every path (`pg_units_to_send()`, `stock_taken`, sets too); a second switch for units already sent, off by default.

Related: docs/memory/platform/update-package-extraction.md, docs/memory/platform/restore-files-placement.md, docs/memory/erp/erp-profit-report.md, docs/memory/workflow/decisions-made-product-141.md
