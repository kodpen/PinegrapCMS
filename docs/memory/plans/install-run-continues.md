---
name: install-run-continues
description: Plan (owner 2026-11-30): a new installation the server cuts off continues where it stopped and still runs its last steps (site name, template, new dashboard); IR1 to IR3
priority: 8
---

## What is asked?
- Owner (2026-11-30, the architect's window), after installing the dev site: "sunucu zaman aşımı olduğunu düşündüğüm (son versiyon geçişi 50sn yazıyordu) bir hata verdi, sayfayı yeniledim site hazırdı oturum açtım ve upgrade ekranı geldi kalan adımlar için upgrade tıkladım 70 sn sonra işlem bitti." And: "durma işlemi hoş olmadı, yinede sorun sayılmaz göz atmak mantıklı".
- What the code does (`install/index.php`): the starter dumps are of version 2021.3. The dump is loaded a step a request, but the last request then runs every version up to the open one in one go (`install_run_upgrades()` with `stream`); every release makes it longer. The upgrade screen runs one version a request (`release/upgrade-runner-behavior.md`).
- What a cut costs, which he could not see: the steps written after that call never run. The site's name, the chosen design template, the new dashboard and its marker, the scheduled checks, the legal documents and picture switches, the shipping e-mail and the signing-in "Set up your site" are lost without a word; the upgrade screen later finishes the versions only.
- The screen says only "The installation stopped before it finished."
- Priority 8, the architect's: a new site left half set up, silently.

## Which rule holds after it?
- No request of a new installation runs more versions than fit the pass budget (`install_pause_budget()`, `release/migration-long-steps.md`): it ends and the screen posts the form again, as a restore's steps do (`pg_install_stream_continue()`).
- The steps after the last version are owed from the moment the site is created and run once, whichever door finishes the versions: the installing screen, the installer opened again, or the upgrade screen an administrator runs.
- A request that ends without its end is posted again by the screen; a person reads "stopped" only when the same point fails twice, with a button that continues.

## What must it never do?
- Keep the administrator's password anywhere but the form: what the last steps need is kept beside the installation's state, the password never (a first sign-in stores the modern hash).
- Open the installer's lock to anything but the continuation of that one installation: its id opens no other action, and nothing after the last step or after an hour.
- Run a last step twice, or give a restored backup the steps only a starter site gets.
- Change the command line installation: it has no time limit and stays one run.

## Which steps? (tests red first; each waits for the one before it)
- IR1 (M) the versions across requests: a starter or backup installation runs its versions inside the pass budget, keeps its place in the installation's state and lets the screen post again; the last steps still run in the request that writes the last version. Opened on a sandbox with a web server limit of 20 s: a starter site installed to its last screen.

- IR2 (M) after IR1: the owed steps and the cut. What the last steps need is written with the state; the upgrade screen and the installer opened again run them when the versions are done and say which were applied; a frame that ends without its end is posted again. Opened on a sandbox: the request killed while the dump loads, between two versions and inside the last one; each time the name, the template and the dashboard are there.

- IR3 (S) close-out after IR2: the facts to `release/upgrade-runner-behavior.md` and `platform/`, this file deleted.

## What is not covered?
- Newer starter dumps, which would shorten every installation: the dumps' content and layout are the owner's (`workflow/decisions-made-data.md`); not asked.
- The design step itself: `new-site-design-choice.md`.

Related: docs/memory/release/upgrade-runner-behavior.md, docs/memory/release/migration-long-steps.md, docs/memory/ui/first-day.md
