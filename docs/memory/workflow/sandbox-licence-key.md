---
name: sandbox-licence-key
description: PINEGRAP_LICENSE_KEY: how tools/setup_sandbox.sh gives a sandbox a Pinegrap licence key for a real answer from Pinegrap AI or 3D, and what a worker never does with the key or that sandbox
---

## How does a sandbox get a licence key?
- The owner sets the environment variable `PINEGRAP_LICENSE_KEY` in the cloud environment and deletes the key when the work is done. The owner alone does both: no session asks for a key, sets one or replaces it.
- `tools/setup_sandbox.sh` saves it as Site Settings › General does (`config.subscription_key`, normalised, its shape checked) once the installer has built the schema, through `tools/sandbox_license_key.php`. It says one of: "licence key set", "no licence key in the environment", or that the value has not the shape of a licence key and was not saved. It never says the value.
- The script takes the variable out of the environment of everything it starts (MariaDB, PHP's server, the installer's requests); only the saving step sees it. A server started again by hand is started as `env -u PINEGRAP_LICENSE_KEY php -S …`.

## What does a worker never do with it?
- Never prints, copies or logs the key or a part of it: no `echo`, `env`, `printenv` or `set` whose output shows it, no command that has it as an argument, no `SELECT` of `config.subscription_key`.
- Takes no picture of Site Settings › General while a key is saved: the box shows it.
- Never puts a dump of that sandbox's database anywhere, a PR, an issue, a channel or an artifact.

## What does the PR say?
- "Tried with a real answer on a sandbox", and nothing of the key.
