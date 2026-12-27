---
name: readme-screenshots
description: The README's pictures in .github/readme/: which files, why light only, the 3D look and the phones, the script that takes them again
---

## Where are the README's pictures?
- `.github/readme/*.webp`, shown by `README.md`, `README.tr.md` and `README.de.md`. The three have the same visual parts in the same order; the alt texts and captions are in each README's language.
- `docs/` never reaches `main` (`project-overview.md`) and GitHub's front page shows `main`'s README, so the images live under `.github/`, which a release keeps.
- Order: `logo`, `hero`, "Design templates" (`templates-tour`, `templates-wall`), "Pinegrap AI and Claude" (`assistant`, `site-keeper`), "Page Design Studio and Artifact Canvas" (`artifact-canvas`), "Screenshots" (six screens, `phones`, then the closed "More screens" list).
- Owner (2026-12-27): of two screens that show much the same, one picture is kept; the planning board has one, the Workspace calendar is told in the text.

## Is there a light and a dark version?
- No. Owner (2026-12-27): every picture is one file, the panel in its light scheme; a second file for the dark scheme only doubles what the repository carries. The Page Design Studio has no light look, so `hero` and `page-designer` show it dark.
- "More screens" (`automation-flow`, `connections`, `erp-invoices`, `dashboard-visitor-map`) are not taken by the script.
- `templates-tour.webp` is animated (six template sites that fade into each other, about 1.6 MB); a reader who asked for reduced motion gets `templates-tour-still.webp`, by `<picture>` with `prefers-reduced-motion: reduce`.
- `logo.webp` is the full logo (`assets/images/pinegrap-logo.svg`) animated, drawn from the vector at 2x (880x222, shown at 440 px), 6 s at 12 fps, about 1.2 MB.

## How are they taken again?
- `tools/showcase/readme_pictures.js`, on a sandbox (`tools/setup_sandbox.sh`) filled with `tools/showcase/seed.php` (`showcase-seed.md`): `node tools/showcase/readme_pictures.js --base=http://127.0.0.1:8000`; its header says what each option does.
- Four steps, each alone with `--only=`: `sites` (the template sites and the editor), `canvas` (the Artifact Canvas; it needs a phone picture of `sites`), `panel` (the panel screens), `compose` (everything written to `.github/readme/`). A changed frame needs `compose` alone.
- A second seed on a new database does nothing while `pinegrap/data/showcase_seed.json` is there: move it away first.
- The web application firewall in block mode refuses headless Chromium: put `waf_mode` on `monitor` in the sandbox first.
- A retake keeps the file names, so the READMEs do not change. Every retake adds its bytes to the history: take only what changed.
- `tools/screenshots/` is something else: a step's own screen check (`ui/panel-screenshots.md`).

## How do the 3D pictures and the phones work?
- Owner (2026-12-27): the pictures have 3D in them. `hero`, `templates-wall`, `phones`, `site-keeper` and the cards of `artifact-canvas` stand in CSS perspective; the solids are drawn by the script's own WebGL shader. Panel screens stay flat so they can be read.
- A page's top buttons stood in the phone's round corners. `safeScreen()` now puts a status bar above the page and a home line under it, in the page's own colours, and the screen is clipped to the frame.

## What about the Pinegrap AI pictures and text?
- `readme-ai-section.md`.
