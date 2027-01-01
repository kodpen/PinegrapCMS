// Adds the op 'rel-add' to APPLY: a new entry of the newest version on the release notes page, with the group's count,
// the total and the Feature filter raised. {op:'rel-add', area, after, title, text}; area is the group's title, after the
// title of the entry it stands behind. FILTER is the Feature filter's count before the change.
(function () {
  if (window.__applyRel) return; window.__applyRel = true; const base = window.APPLY;
  window.APPLY = async function (job, opts) {
    opts = opts || {}; const mine = job.ops.filter(o => o.op === 'rel-add');
    const log = await base(Object.assign({}, job, { ops: job.ops.filter(o => o.op !== 'rel-add') }), opts); if (!mine.length) return log;
    const b = StyleDesigner.aiBridge(); const r = b.treeJSON(); const t = typeof r === 'string' ? JSON.parse(r) : r; const S = PGD.byId(t, 'v2026-11-0').node; let k = 0; const FILTER = job.filter || 455;
    for (const o of mine) {
      const a = S.children.find(x => x.props.cssClass === 'pg-rel-area' && x.children[0].props.text.startsWith(o.area + ' <')); const u = a && a.children[1];
      if (!u) { log.push('MISS area ' + o.area); continue; } if (u.children.some(l => l.children[1].props.text === o.title)) { log.push('HAS ' + o.title); continue; }
      const i = u.children.findIndex(l => l.children[1].props.text === o.after); if (i < 0) { log.push('MISS after ' + o.after); continue; }
      const n = JSON.parse(JSON.stringify(u.children[i])); let q = 0; (function w(x) { x._id = 'sd_rel' + Date.now().toString(36) + '_' + k + '_' + (q++); (x.children || []).forEach(w); })(n); k++;
      n.children[1].props.text = o.title; n.children[2].props.text = o.text; const was = u.children.length; u.children.splice(i + 1, 0, n);
      a.children[0].props.text = a.children[0].props.text.replace('>' + was + '<', '>' + (was + 1) + '<'); log.push('rel+ ' + o.title);
    }
    let c = 0; (function w(n) { const p = n.props || {}; if (p.cssClass === 'pg-muted' && p.text === String(FILTER)) { p.text = String(FILTER + k); c++; } const m = /^(.+ · )(\d+)( changes)$/.exec(p.text || ''); if (m && c < 2) { p.text = m[1] + (+m[2] + k) + m[3]; c++; } (n.children || []).forEach(w); })(t); log.push('counts ' + c);
    if (!opts.dry) b.apply(t); return log;
  };
})();
