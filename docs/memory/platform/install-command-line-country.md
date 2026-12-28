---
name: install-command-line-country
description: PG_INSTALL_DESIGN=later with PG_INSTALL_COUNTRY and PG_INSTALL_TIMEZONE: the command line and Docker install a new site in its country's region; why no template key is taken
module: install_country
---

## How is a site installed in its own country's region? (#20037)
- `PG_INSTALL_DESIGN=later` posts `design_template` = `later`: the screen's new path (`install-baseline-path.md`), the words of `PG_INSTALL_LANGUAGE`, no sample content. The site is closed to visitors until its first design (`install-design-later.md`); the last line says so.
- `PG_INSTALL_COUNTRY` (two letters) and `PG_INSTALL_TIMEZONE`, both optional, are posted as `install_country` and `install_timezone`; without them the language's home country and that country's time zone.
- `later` is the one value. All 57 shipped templates have widgets whose layouts the editor's JavaScript builds (`pg_design_template_starter_kinds()`), so none installs without a browser; a test fails when one does, and its key could then be taken.
- Refused before anything is written, by name: another value of any of the three, and `PG_INSTALL_STARTER` set together with `PG_INSTALL_DESIGN` (the classic sample keeps its own region). An empty variable is not set, as Docker passes it.
- Without `PG_INSTALL_DESIGN` nothing changed: `english_default` as before; a country or time zone given is checked, and a `note:` line says the classic sample site keeps its own; of the two, the country alone decides whether its checkout asks for the Turkish legal documents.
- Docker: `docker-compose.yml` hands the three to the install service, empty when not set.

## How was it checked?
- #20037, MariaDB 10.11: without the new variables the database equals development's but for the password hash, and the printed steps are the same; `later` with JP, DE (by language) and ES; each wrong value left the database and files untouched. `docker/install.sh` was run outside a container.
- Tests: `tests/install_cli_test.php`.

Related: docs/memory/platform/install-command-line.md, docs/memory/platform/install-country-field.md, docs/memory/platform/install-design-later.md
