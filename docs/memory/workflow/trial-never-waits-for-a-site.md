---
name: trial-never-waits-for-a-site
description: Working rule (2026-12-30): a PR's trial never waits for a site another job uses; where dev is taken, a second site is opened beside it and the trial runs there
---

## What is the rule?
- A trial a PR needs (a walk on a site, a count, a payment in test mode) never waits because the site it would run on is in use. Where dev is held by another job, a count that must not be disturbed for one, the trial runs on a second site: a copy with its own database, development's tip merged with the PR's branch.
- The session that would have waited asks the test coordinator for the second site. Nobody holds a finished PR back for a later update of dev.
- The second site has its own database and touches nothing of dev.

## What can a second site not do?
- What needs an address the outside reaches, or a key bound to dev's address. Seen on 2026-12-30: a payment service could not reach the copy, so its notices were fetched and handed to the copy signed; the copy could not ask the assistant itself, so the questions went over dev's connection and the PR's code read the answers.
- Such a limit is written under "Could not verify" of the PR. It does not hold the label when the rest is measured.

## Why?
- Owner (2026-12-30, agent channel message 13543): "elimizde güç varken 3 pr denenmesi için yereldeki saçma bir siteyi beklemesi mantık dışı, istersek 1000 tane yeni dev.pinegrap.com yaratırız bize engel biziz."
- That evening two PRs waited for the next day's update of dev while a night count ran there. The second site stood within minutes and both were tried the same hour.

Related: docs/memory/workflow/sandbox-on-windows.md, docs/memory/workflow/test-coordinator.md
