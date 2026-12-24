---
name: install-asks-country-cli
description: Step IC5 of plans/install-asks-country.md: the command line and Docker install take the new path with PG_INSTALL_DESIGN, the country and the time zone; without it nothing changes
---

## Why a step of its own?
- IC1 gives the rule and IC2 the screen; an install from the command line or a container never sees the screen and went on taking the region from the language.
- Architect (2026-12-24, asked by the coordinator of IC1): the command line takes the same path as the screen, opted into by one variable, so no running script changes.

## What does IC5 build? (M, after IC2)
- `PG_INSTALL_DESIGN` = `later` or a template's key puts the install on the new path: the baseline, the words of the language, the region by `PG_INSTALL_COUNTRY`, the time zone by `PG_INSTALL_TIMEZONE`.
- Without `PG_INSTALL_DESIGN` the install is byte for byte today's.
- An unknown value of any of the three stops before anything is written, with a sentence that names the variable and the values it takes.
- `PG_INSTALL_STARTER` together with `PG_INSTALL_DESIGN` is refused: the classic sample keeps its own region.
- A template key is taken only if that template installs without a browser tab; else `later` is the one value, and the help says so.
- Docker passes the three variables through (`platform/docker-image-publishing.md`); the help lists them from this step on.
- Tests first: each variable's refusal, the unchanged path, the region a country gets through `pg_install_region_for_country()`.

## What does it change in IC1?
- IC1's line "the sample keeps its own region" is printed only when `PG_INSTALL_COUNTRY` or `PG_INSTALL_TIMEZONE` is set.
