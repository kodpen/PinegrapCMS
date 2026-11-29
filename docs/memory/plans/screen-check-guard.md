---
name: screen-check-guard
description: Plan (owner 2026-11-29): CI refuses a pull request that changes a panel screen and leaves the body's "Screen check" empty; one step SG1, which also closes the plan
priority: 6
---

## What is asked?
- Owner (2026-11-29): a worker that builds a screen opens it, and the rule cannot be left out without anyone seeing (`workflow/screen-step-opens-screen.md`). Today only the merging session's reading of the body checks it.

## What is there today? (read 2026-11-29)
- `tools/check_pr.php` judges a branch's commits and changed files; it never sees the pull request's body. CI runs it in the job `guards` of `.github/workflows/php-checks.yml`, for a pull request to `development` that is not a draft; `tools/pre_push.sh` runs it before a push, where no body exists.
- The workflow starts on `opened`, `synchronize`, `reopened` and `ready_for_review`: a body edited after the last push is not checked again.
- The body's section is `## Screen check` (`.github/pull_request_template.md`); a PR that changes no screen writes "none:" and why.

## What does the guard refuse?
- A branch that changes a file under `pinegrap/` (language files, `.min.js` and `.min.css` bundles and `assets/lib/` not counted) while the body has no `## Screen check` section, or the section holds nothing but the template's comment and an empty list mark.
- A branch whose added lines under `pinegrap/` carry markup (an HTML tag or a `class` attribute in PHP or JavaScript, or any line of a stylesheet) while the section says "none" without a reason after it.
- Its message names the section and `workflow/screen-step-opens-screen.md`. It is a guard against forgetting: what a filled section says is read by the merging session.

## Where does it run, and where must it stay silent?
- In CI only, where a body exists. Without a body in the environment (a push, `pre_push.sh`) it says nothing and fails nothing.
- A merge train, `development`, `main` and a Dependabot pull request skip it, as they skip the author check. A branch that changes nothing under `pinegrap/` skips it.
- A pull request already labelled `ready` is not pushed again and so is never judged; the guard does not go back through open PRs.

## What must it never do?
- Put the body into a `run:` line: `${{ github.event.pull_request.body }}` reaches the script only through `env:`, as `HEAD_REF` does. A body is text anyone with a PR can write.
- Print the body. Run the whole checks job again for an edited body.

## In which states does it break? (each a test, red first)
- The body is empty or missing (a PR opened through the API). The heading is there with other letter case, spaces after it or `\r\n` line ends (GitHub sends those). The section is the last one of the body. The comment is left and one real line follows. "none" stands alone, "none:" has its reason.
- A PHP change without markup (a query, an API answer) with "none: no screen changes" passes. A stylesheet line with "none" alone fails.

## Which step?
- SG1 (M): pure functions in `tools/check_pr.php` (the section's text out of a body, the markup lines out of a diff, the problem for the two) with their cases in `tests/check_pr_test.php`; the body passed by `env:` in `guards`; a body edited after the last push judged again by a small job of its own that runs on `edited` and takes seconds. The PR shows one run refused and one passed.
- The same PR closes the plan: the guard's lines join `workflow/branch-guards.md`, "What checks it?" of `workflow/screen-step-opens-screen.md` names the guard, and this file is deleted.

## What is not covered?
- Judging whether the screens named were opened; a picture attached to a PR; the designer's canvas and site pages.

Related: docs/memory/workflow/screen-step-opens-screen.md, docs/memory/workflow/branch-guards.md, docs/memory/workflow/merge-review.md
