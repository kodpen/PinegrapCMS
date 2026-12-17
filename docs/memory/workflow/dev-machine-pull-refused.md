---
name: dev-machine-pull-refused
description: dev.pinegrap.com's pull stops with "local changes would be overwritten" for hundreds of files whose content is unchanged: the cause (stale sizes in the index), how to tell, the fix
---

## What is seen?
- On dev.pinegrap.com's checkout `git pull` or `git merge --ff-only origin/development` ends with "Your local changes to the following files would be overwritten by merge" and "Aborting", naming hundreds of files nobody edited. `git status` lists them as modified; `git diff --shortstat` shows one file, the site's own `pinegrap/data/config.php`.
- Seen on 2026-12-17: 601 files, the checkout 662 commits behind; the owner's own pull stopped the same way and the human tester could not find what had landed that day.

## Why does git refuse?
- The files were written again with other line ends (LF where the index had recorded the CRLF copy): the content git stores is the same, the size on disk is not.
- Git takes a file whose size differs from the size the index recorded as changed without reading it, and `git update-index --refresh` says "needs update" for the same reason. `core.autocrlf` (true in Git for Windows' own config) changes nothing here.

## How is it told from a real change?
- `git diff --quiet -- . ':!pinegrap/data/config.php'` exits 0: nothing but the config file differs.
- For one file: `git ls-files --debug <file>` shows the recorded size, `git hash-object <file>` equals `git rev-parse HEAD:<file>`.
- A file that does differ is the owner's: it is never staged, reverted or stashed (`dev-machine-testing.md`).

## How is it put right?
- Record the unchanged files again, the config file left out: `git status --short | awk '$1=="M"{print $2}' | grep -v '^pinegrap/data/config.php$' | xargs -d '\n' git add --`. The index holds the same blobs before and after (`git ls-files -s | sha1sum`), and `git status` then lists only the config file.
- Then `git merge --ff-only origin/development`, on `development` and not ahead, as always.
- Afterwards the schema steps the pull brought are looked for and run only with the owner's yes (`dev-machine-unrun-steps.md`).

## What is told to the tester?
- What landed on `development` is not on the test site until the site is pulled: before the human tester is told what to try, the checkout's `git rev-list --count HEAD..origin/development` is read, and the message waits for the pull.

Related: docs/memory/workflow/dev-machine-testing.md, docs/memory/workflow/dev-machine-unrun-steps.md, docs/memory/workflow/sandbox-and-environment.md
