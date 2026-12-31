window.SCAN = async (l, scope) => { let from = 0, d; for (let i = 0; i < 80; i++) { d = await fetch('/pinegrap/translations_action.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'update', language: l, scope, engine: 'manual', from, token: window.software_token }) }).then(r => r.json()); if (d.extracting) { from = d.next; await sl(900); continue; } break; } return JSON.stringify(d).slice(0, 300); };
window.ROWS = async (l, p, q) => { const h = await fetch('/pinegrap/translations.php?language=' + l + (p ? '&page_id=' + p : '') + (q || ''), { credentials: 'same-origin' }).then(r => r.text()); const d = new DOMParser().parseFromString(h, 'text/html'); return [...d.querySelectorAll('.pg-tr-row')].map(r => [r.dataset.stringId, r.dataset.state, r.dataset.format, r.querySelector('.pg-tr-source').innerHTML, r.querySelector('textarea').value]); };
// Turns the "Coming soon" lines of a version into its release: FLIP(day, month, year, dry). Needs the editor helpers.
window.FLIP = async (d, m, y, dry) => {
  const M = { en: 'January February March April May June July August September October November December', tr: 'Ocak Şubat Mart Nisan Mayıs Haziran Temmuz Ağustos Eylül Ekim Kasım Aralık', es: 'enero febrero marzo abril mayo junio julio agosto septiembre octubre noviembre diciembre', ru: 'января февраля марта апреля мая июня июля августа сентября октября ноября декабря' };
  const mn = l => M[l].split(' ')[m - 1];
  const D = { en: `${d} ${mn('en')} ${y}`, tr: `${d} ${mn('tr')} ${y}`, es: `${d} de ${mn('es')} de ${y}`, ru: `${d} ${mn('ru')} ${y}`, ko: `${y}년 ${m}월 ${d}일` };
  const F = window.FLOG = []; const HL = 'Artifact Canvas, Workspace flows, selling on eBay and Etsy';
  const get = () => { const t = StyleDesigner.aiBridge().treeJSON(); return typeof t === 'string' ? JSON.parse(t) : t; };
  const pass = async (key, fn) => { await goPage(key); await sl(500); const t = get(); let c = 0; (function w(n, p) { if (n.props) c += fn(n.props, n, p) || 0; (n.children || []).forEach(k => w(k, n)); })(t, null); if (!dry) StyleDesigner.aiBridge().apply(t); F.push(key + ' ' + c); await sl(500); };
  let inOld = false;
  await pass('p1112', (q, n, p) => {
    if (q.id === 'v2026-4-10') inOld = true; if (q.id === 'v2026-4-9') inOld = false;
    if (q.text === '<strong>2026.11.0</strong><span>Coming soon</span>') { q.text = '<strong>2026.11.0</strong><span>Latest release</span>'; p.props.cssClass = ''; return 1; }
    if (q.text === '<strong>2026.4.10</strong><span>Latest release</span>') { q.text = '<strong>2026.4.10</strong><span>17 October 2026</span>'; return 1; }
    if (q.text === 'Coming soon') { q.text = 'Latest release'; q.cssClass = 'pg-tag pg-tag-muted'; return 1; }
    if (inOld && q.text === 'Latest release') { q.text = 'Released'; return 1; }
    if (/^Release date to be announced · /.test(q.text || '')) { q.text = q.text.replace('Release date to be announced', D.en); window.__chg = q.text; return 1; }
  });
  await pass('p1116', q => { if (q.text === `<strong>2026.11.0</strong><span>Coming soon · ${HL}</span>`) { q.text = `<strong>2026.11.0</strong><span>${D.en} · ${HL}</span>`; return 1; } });
  await pass('p1114', q => { if (q.text === '2026.4.10') { q.text = '2026.11.0'; return 1; } if (q.text === '17 October 2026') { q.text = D.en; return 1; } });
  if (dry) return F;
  F.push(String(await goPubAny(['p1112', 'p1116', 'p1114'], '')).slice(0, 160));
  if (!/^done/.test(F[F.length - 1])) return F;
  const home = { tr: "Yapıt Tuvali, Çalışma Alanı akışları, eBay ve Etsy'de satış", es: 'Artifact Canvas, flujos de Workspace, venta en eBay y Etsy', ru: 'Artifact Canvas, потоки Workspace, продажи на eBay и Etsy', ko: 'Artifact Canvas, Workspace 플로, eBay 및 Etsy 판매' };
  const latest = { tr: 'Son sürüm' };
  const map = l => ({ [D.en]: D[l], '2026.11.0': '2026.11.0', [`<strong>2026.11.0</strong><span>${D.en} · ${HL}</span>`]: `<strong>2026.11.0</strong><span>${D[l]} · ${home[l]}</span>`, ...(l === 'tr' ? { '<strong>2026.11.0</strong><span>Latest release</span>': `<strong>2026.11.0</strong><span>${latest.tr}</span>`, '<strong>2026.4.10</strong><span>17 October 2026</span>': '<strong>2026.4.10</strong><span>17 Ekim 2026</span>', [window.__chg]: `${D.tr} · ${/· (\d+)/.exec(window.__chg)[1]} değişiklik` } : {}) });
  const de = s => { const t = document.createElement('textarea'); t.innerHTML = s; return t.value; };
  for (const l of ['tr', 'es', 'ru', 'ko']) for (const p of (l === 'tr' ? [1112, 1116, 1114] : [1116, 1114])) {
    await SCAN(l, 'page:' + p); await sl(600); const T = map(l);
    for (const r of [...await ROWS(l, p, '&filter=pending'), ...await ROWS(l, p, '&filter=machine')]) { const s = de(r[3]); if (T[s]) F.push([l, p, ...await TR(l, r[0], T[s], '')].join(' ')); else F.push('LEFT ' + l + ' ' + p + ' ' + r[0] + ' ' + s.slice(0, 80)); await sl(300); }
  }
  F.end = 1; return F;
};
