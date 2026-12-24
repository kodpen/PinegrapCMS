---
name: two-step-without-script
description: The second step of a sign-in (mfa.php) with scripts off: the link to the recovery code box, which box opens, why the box takes nine characters
module: mfa
---

## How is the recovery code box reached without scripts?
- "Use a recovery code" is a link then (`<noscript>`, `mfa.php?use=recovery`) that draws the page with that box, "Use a code from the app" the way back (`?use=totp`; none while the authenticator keys cannot be read). With scripts the same words are buttons that swap the two boxes; they stay hidden until the script runs.
- The box not shown is disabled, so one code is posted. The sign-in waits in the session: the link costs no attempt.

## Which box does the screen open on?
- `pg_mfa_screen_recovery_mode()`: the recovery box while the keys cannot be read, the box a refused code was typed for, else the one the address asks for, else the app's.

## Why does the recovery box take nine characters?
- Without scripts it is a plain box, and a code typed with its dash (XXXX-XXXX) was cut at eight and refused. With scripts a line after the box sets eight before the OTP component reads it.

## Which symptom did it fix?
- The button did nothing and the box in reach took six characters: somebody without their phone could not sign in.

Test: `tests/mfa_sign_in_hunt_test.php`.

Related: docs/memory/ui/otp-fields.md, docs/memory/core/two-step-sign-in.md, docs/memory/ui/secure-screens-without-script.md
