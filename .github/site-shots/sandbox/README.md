# Panel screenshots from the repository sandbox

Playwright scripts that take the pinegrap.com panel screenshots from a
throwaway sandbox (`bash tools/setup_sandbox.sh`, admin / sandbox-admin,
http://127.0.0.1:8000). `lib.js` holds the shared helpers (desktop Chrome
user agent for the firewall, CDN files answered from the repository copies).

- Sign in once with `seed_ws.js`; it writes `state.json` next to the scripts
  (not committed).
- Shots go to `out*/` folders next to the scripts (not committed).
- `fshot.js <sec|flow> <dark|light>`, `aishot.js <dark|light> <scale>`,
  `cv6.js <dark|light> <scale> [full|draw]` with `H=860` take the
  /features "In the panel" screens at 1480 x 860.
- `lang1.js` adds the languages de, es, fr, tr; `cv5.js` makes the
  webinar banner canvas; translations go into the `translations` table.
- Edit `ROOT` in `lib.js` when the checkout is not at /root/sb/PinegrapCMS.
