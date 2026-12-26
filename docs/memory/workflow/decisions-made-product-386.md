---
name: decisions-made-product-386
description: Decisions made, product part 386 (2026-12-25, architect): the update package's size, a restore on a full disk, a return invoice in profit, the units a cancelled order puts back
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-385.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## How large may the update package be?
- Measured with the updater of 2026.4.10 at 128M, 300 downloads each on PHP 8.3 and 7.4 (confirmed 1, 2026-12-25): at 68.4 MB 23 and 11 broke; at 64.1 MB none, peak 124 of 126 MB; at 59.9 MB none, peak 116; at 56.0 MB none, peak 108.
- The package grew from 55.1 to 68.1 MB between 21 and 25 December: French and Spanish are new (6.4), German and Turkish grew 0.8, the rest is code.
- The sizes are packed: a language is 11 MB unpacked and 3.2 packed; the strongest packing saves 2.8 MB. Nothing reads 1.2 MB (source maps, an old icon font, samples); the 120 sources beside their built files are 4.2 MB, and development mode serves them.
- The package is built by the vendor's pinned tool (`release/release-packages.md`): leaving a file out or packing tighter needs a new file from the vendor.
- The open version's own updater writes the download to disk: peak 2 MB while downloading, 14 MB at its highest step (confirmed 1, 2026-12-25). Its 120 s limit needs 4.3 Mbit/s for 64 MB.
- 2026.4.10 downloads a file by a fixed name (`pg_update_package_file()`); the open version asks `/releases/latest` (`platform/vendor-api-update.md`). 2026.4.10 has no upload by hand.
- Two ways by hand, both walked: the new `download_assistant.php` copied over the old one and opened (with a sandbox's keys; the real keys not tried); the package unpacked over the site, then `pinegrap/install/` opened.
- Taking the sources out as well gives 62.2 MB, built and measured: the designer's own sources are read on every site and stay.
- What the package holds is the owner's: `decisions-made-product-385.md` (nothing changes). The release workflow reports the package's size and growth and refuses nothing.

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

Related: docs/memory/platform/update-package-extraction.md, docs/memory/platform/vendor-api-update.md, docs/memory/release/release-packages.md, docs/memory/platform/restore-files-placement.md, docs/memory/erp/erp-profit-report.md, docs/memory/workflow/decisions-made-product-141.md
