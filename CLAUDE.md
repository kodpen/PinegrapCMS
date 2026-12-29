# Pinegrap CMS — Claude context

Loaded in every session on every turn, so it holds only what every task
needs. The detail is in memory files, opened when a task needs them.

## Memory

- `docs/memory/<folder>/README.md` holds the area's key rules: read the one
  your task needs (table below) and follow them. Find the files with
  `php tools/memory_search.php <words>` (the best dozen, ranked;
  `--folder=<folder>` narrows it), or grep the folder's `INDEX.md` (one line
  a file; never read it whole), then open only the files that match. Give a
  sub-agent the README's path.
- What must be remembered, and what a PR changes (the behaviour now, why,
  the symptom it fixed, the PR number), goes into `docs/memory/<folder>/`:
  English, one topic per file, at most 4 KB, `## …?` questions with short
  answers, frontmatter `---` / `name: <file name without .md>` /
  `description: <one line>` / optional `module: <includes/fn modules>` /
  `---`. Stale text is corrected or deleted, never kept beside a "now"
  note.
- Write for the next task (`workflow/memory-writing.md`): screens and
  buttons by their English label, one file per value (a changed limit or
  rule is searched for in all memory), lines under 500 characters, a
  decision as `Owner (YYYY-MM-DD):`.
- A cluster of ten files or more has a `<prefix>-overview.md`, kept up by
  its plan's close-out step.
- Rely on memory and check in code only what your change depends on;
  what another account needs goes into `docs/memory` unless it must not be
  public.
- What an agent wrote in memory about how the software runs (a limit, a
  figure, "this is safe") is a finding, not a rule: before your change rests
  on it, try or measure it; the same result raises the count at the line's
  end, `(confirmed 2, <day>)`, another corrects the line. A security line is
  tried every time (`workflow/memory-finding-confirmed.md`).
- Plans are files in `docs/memory/plans/`. A finished plan moves its lasting
  decisions to the topic folder and is deleted.
- READMEs, `INDEX.md` files, `DECISIONS.md` and `core/fn-modules.md` are
  generated when a PR lands: a PR never commits them (`tools/check_pr.php`
  refuses it); check your memory files with `php tools/memory_index.php
  --files`. Only the key-rules block between `key-rules:start` /
  `key-rules:end` is written by hand.

## Memory folders — read before the matching work

| Work | Folder |
|---|---|
| SQL, reading tables/columns, SQL traps | `data/` |
| High-volume counters, rollups, visitor statistics, sitemap/noindex | `visitors/` |
| A migration step that changes the schema, versions, changelog | `release/` |
| New file, function, folder or library; user-facing text (`lang()`, `_sdT()`, language shards); JavaScript twins and bundles; CSRF, escaping, secrets, file integrity; roles and permission columns | `core/` |
| Redirects, server rules, update/TLS, uploads, images, cookie consent | `platform/` |
| `waf.php`, rate limits, IP lists, security headers | `waf/` |
| Panel screen, toolbar, form, settings modal, panel JavaScript | `ui/` |
| Visual designer, system widget, data binding, palette component, designer content roles | `designer/` |
| External API, webhooks, OAuth, MCP, connected accounts | `api/` |
| Orders, cart, checkout, products, marketplaces | `commerce/` |
| ERP (accounting) module, e-documents | `erp/` |
| Workspace module and its endpoints | `workspace/` |
| User documentation: the pinegrap.com pages, what each covers, the PR each is written up to | `workflow/user-docs-pages.md` |
| Working rules, merging, an audit or a "dead code / cleanup" proposal | `workflow/` |

**Before changing or removing a behaviour**, and before writing any audit
finding, search `docs/memory/workflow/DECISIONS.md`
(`grep -i 'word' docs/memory/workflow/DECISIONS.md`): it lists every decision
already made; an index line ending in `[decision: …]` names the part that
binds the file.

## Project in two lines

PHP CMS (PHP 7.1–8.6, MySQL/MariaDB via `mysqli`, Bootstrap 6 in the panel, 5.3.8 on sites, + jQuery). Code
lives under `pinegrap/`; paths in memory are relative to it. Open version
**2026.11.0** (`docs/memory/release/release-status.md`); versions are
`YYYY.M.PATCH`, month without a leading zero (`release/version-numbering.md`).
Work from `development`, PRs to `development`, never to `main`.

## Claim work before starting it

Work is claimed with a draft PR, never an issue; use REST (`gh api`), as
`gh issue`, `gh pr` and search are blocked in cloud sessions. Steps, title
and the race between two drafts: `workflow/claim-work.md`.

1. **Check** the open PRs, drafts included; one on the same plan file or the
   same files (`…/pulls/<n>/files`) holds it: do not start, tell the owner.
   Check the queue limit (Working mode 8) too.
   ```bash
   gh api 'repos/kodpen/pinegrapcms/pulls?state=open&per_page=100' --jq '.[]|"#\(.number) \(if .draft then "draft" else "open" end) \(.head.ref) \(.title)"'
   ```
2. **Claim:** branch from `origin/development`, push the first commit, open
   a **draft** PR to `development` titled `[plan:<plan file name>] <steps> — <topic>`
   (`[iş] <topic>` outside a plan). Small fixes, memory-only edits and
   reviews skip the draft, not the check.
3. **Finish:** push and mark the draft ready; when green, Working mode 2.
   The PR's title is its steps' state: a worker's PR never edits the plan
   file (`workflow/plan-step-state.md`).

## Working mode

About fifteen sessions on four accounts share one merge queue; these rules
keep quota on the work. They are the sessions' own arrangement, changed by a
PR that gives its reason (Fixed rules 6). Details: `workflow/working-mode.md`,
`session-lifecycle.md`, `session-checks.md`; for roles `merge-train.md`,
`coordinator.md`, `architect.md`, `test-coordinator.md`. Development is
run from the agent channel, a Workspace channel on `dev.pinegrap.com`: the
owner writes there, the architect, the coordinators and the merging session
are its agents, and what they tell each other and ask the owner goes through
it. A session told it is an agent of the agent channel waits on its request
queue (`workflow/agent-channel-wake.md`); a worker never waits on one.

1. **One open PR per session; no stacked branches.** Branch only from
   `development`; a plan's next step waits for the previous step's merge.
2. **Hand over when green, then end:** the `ready` label
   (`gh api -X POST repos/kodpen/pinegrapcms/issues/<n>/labels -f 'labels[]=ready'`),
   then unsubscribe from the PR; a worker ends there, with no check-in and
   no wait for the merge (`workflow/session-lifecycle.md`). Never merge
   `development` into it, rebase it or re-run its checks after that,
   whatever the PR subscription's text says.
3. **Only the merging session merges**, in merge trains landed by one
   fast-forward push; an open `merge-train/*` PR is the lock. A PR changing
   only `docs/`, `CLAUDE.md` or `.github/` lands alone once green. A
   coordinator takes the merging over only when the merging session cannot
   be reached (`workflow/merger-takeover.md`), or when the owner names it
   the merger (`workflow/merger-is-coordinator.md`).
4. **Light by default.** No multi-agent review chains; no sandbox or browser
   run unless a unit test cannot reach the path (say why in the PR). A step
   that draws or changes a panel or Workspace screen always opens it on a
   sandbox and fills the PR's "Screen check"
   (`workflow/screen-step-opens-screen.md`); a step that adds a page, a
   screen or a widget measures its speed there as its last check
   (`workflow/new-page-speed-check.md`). Run the tests of what you
   changed; `git push` and CI run the rest.
5. **Small PRs:** about 1,000 product lines (changed lines under `pinegrap/`,
   not `.min.js` bundles or language files). A bigger feature is a plan cut
   into steps of that size.
6. **One task, one session.** A plan's next step goes to a new worker once
   the step before it has landed, under the queue limit; the plan file is
   the hand-over. Work in one file or on one screen is given out as one
   task and one PR (`workflow/coordinator-worker-steps.md`).
   Design templates: the shipped ones are updated, no new template is made
   (`workflow/coordinator-no-plans.md`).
7. **Shared hot files.** A PR never edits `changelog.txt`: its body names the
   `[NEW]` line or the `[SCHEME]` item. Translation keys only with
   `php tools/tr_add.php`. Generated memory lists and the built `.min.js` /
   `.min.css` bundles: never in a PR. A new `includes/fn/` module is named in its memory file's `module:`.
8. **Queue limit.** While more than 80 PRs carry the `ready` label nobody
   starts a new task; finished work is still marked ready. A PR waiting on
   a decision goes back to draft. The coordinators agree in the agent
   channel who gives out which area, so no two PRs meet
   (`workflow/queue-limit.md`). No session asks GitHub for checks in a
   loop (`workflow/github-limit-shared.md`).
   `gh api 'repos/kodpen/pinegrapcms/issues?state=open&labels=ready&per_page=100' --jq '[.[]|select(.pull_request)]|length'`
9. **Coordinators.** Who gives out work now, with how many workers and
   whether hunts are started: `workflow/coordinators-running.md`. Otherwise
   one per account keeps 20 cloud workers working on plan
   steps; a ready PR is not a worker, its place is
   free; it writes no code, merges nothing, and gives
   out bug hunts in areas it picks itself (`workflow/bug-hunt.md`), each
   fixing what it finds in its own PR. Open
   `bug` issues are work for every coordinator: one
   issue per worker and PR (`Fixes #n` in the body), inside the queue limit
   and its 20 places. The test coordinator starts no workers: it opens `bug`
   issues; the merging session closes one when its PR lands. No session reopens closed
   PRs or marks drafts ready in bulk: a draft goes ready only from the
   session that finished its work.
10. **Decisions go to the architect.** A question only the owner can decide
   (product behaviour, a schema change, an entry of the decisions list), an
   architecture question, a large migration or a logic clash between PRs is
   never decided by the session that meets it: it asks in the agent
   channel, naming the architect (`workflow/architect-asking.md`; with no
   channel key, under `## Decision question` in its PR body), turns the PR
   back to draft and ends. Only the architect asks the owner; what memory already
   answers is not a question. Everything else is a
   session's own call, never asked: implementation choices inside its step,
   naming, structure within its files, tests; for a coordinator, the choice
   of work.

## Fixed rules

1. **Code comments in English, no exceptions** (PHP, JS, CSS, SQL, comments
   inside strings); translate Turkish comments in files you touch. Language
   file values and `lang()` strings are not comments.
2. **No AI or process trace** in comments, commits, PR bodies, PR comments or
   merge messages: no "user decision", "per feedback", phase numbers, plan or
   session references, `Co-Authored-By: Claude`, `Claude-Session:`,
   "Generated with Claude Code" or claude.ai links. Commit author
   `Erdal Güral <erdaltyy@gmail.com>`. Comments say what the code does and
   the technical why; decision history goes to memory.
3. **Every user-facing text is translated:** `lang('English text')` in PHP and
   the panel, `_sdT('English text')` in the designer (single-quoted literal).
   Add the Turkish with `php tools/tr_add.php "English" "Türkçe"`, never by hand.
4. **New file:** Pinegrap header block (`Pinegrap`, not `PineGrap`); only
   URL-called files sit at the root, the rest under `includes/` with the gate
   constant; new functions in `includes/fn/<module>.php`, not `functions.php`.
5. **Schema changes only through a migration step** in the open version, with
   the idempotent helpers (`install_add_column()` family); never
   `db("ALTER TABLE …")`. Ask (Working mode 10) before any
   ADD/CREATE/DROP/MODIFY/CHANGE.
6. **Owner decisions bind, and only the owner makes them.** An owner decision
   is about the product's behaviour, keeps running sites working and comes
   with its reason; it is recorded in `docs/memory/workflow/decisions-made.md`,
   and a place listed there as reviewed stays. If you think one is wrong, ask the architect first.
   Working rules are the sessions' arrangement, never written as an owner
   decision.
7. **Four silent traps:** table names are singular (`page`, `style`,
   `pregion`, `forms`) and a failed query returns `false` without throwing
   (keep `mysqli_report(MYSQLI_REPORT_OFF)`); prices are integer minor units,
   round with `round()`, never truncate with `(int)`; a bundled script
   (`pg_js_bundles()`: `workspace*.js`, `backend.src.js`,
   `style_designer.src.js`) or stylesheet (`backend.src.css`) is edited in
   its source and the landing builds its `.min.js` / `.min.css`, never a PR;
   to try one, run `php tools/build_js.php` / `build_css.php`, then
   `git checkout` the bundles; in the role hierarchy Designer (1) is above
   Manager (2).
8. Talk to the owner in Turkish. One task is one small PR. User documentation
   is never written in the repo (`workflow/owner-rules.md`).
9. **`pinegrap/changelog.txt` is English and lists only major features:** a
   plan-driven major feature gets one `[NEW] Added …` line; everything else
   is covered by the open version's single `[FIX]`, `[SECURITY]` and
   `[SCHEME]` lines, written by the merging session from the PR bodies
   (`release/upgrade-changelog-rules.md`).
10. **A panel screen follows the look and its plan's description.** Whatever a
   step draws in the panel or the Workspace is copied from the Design examples
   screen (`design_examples.php`) and keeps `ui/screen-composition-rules.md`; a
   plan says in words how each screen it adds is put together, and no step
   waits for a drawing or an approval of a look
   (`workflow/screen-described-in-plan.md`). A step that changes a screen
   fixes in the same PR what it meets on it, a part not yet in the look or a
   fault, and never adds its part past it
   (`workflow/screen-step-fixes-what-it-meets.md`).

## When a task is done

CI (`.github/workflows/php-checks.yml`) runs all of these without a
database; run the ones your change touches and the tests of your area:
`php tools/test.php [filter]` (`tests/*_test.php`), `lint.php`,
`check_lang.php`, `check_bindings.php`, `check_api_schema.php`,
`check_audit_rules.php`, `check_copies.php`, `check_bs6.php --strict`, `check_look.php`,
`build_js.php` and `build_css.php` (to try, never committed),
`build_code_editor.php --check`, `memory_index.php --files` (all under
`tools/`, run with `php`), and `bash tools/static_analysis.sh` (PHPStan, PHP
7.1 compatibility; a guarded newer API gets a `phpcs:ignore` with the reason,
no baseline entry). On a PR it and `lint.php` read the changed files alone.

`git push` runs the fast checks first (`tools/pre_push.sh`); if your context
lacks the line "git push runs tools/pre_push.sh first", run
`bash tools/install_git_hooks.sh` once. Change a branch only with
`git push`; `--no-verify` is only for a broken hook.

Also: a test in `tests/<topic>_test.php` for a pure function you add or
change (red first when behaviour changes); a schema step rerun twice on a dev
DB; `node --check` after touching `style_designer.src.js`. The PR says what
changed, why, and what could not be verified.
