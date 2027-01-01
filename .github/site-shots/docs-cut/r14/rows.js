// Adds the op 'row-after' to APPLY: new table rows after the row whose text holds a given phrase.
(function () {
  if (window.__applyRows) return; window.__applyRows = true; const base = window.APPLY;
  window.APPLY = async function (job, opts) {
    opts = opts || {}; const mine = job.ops.filter(o => o.op === 'row-after'); const log = await base(Object.assign({}, job, { ops: job.ops.filter(o => o.op !== 'row-after') }), opts);
    if (!mine.length) return log;
    const b = StyleDesigner.aiBridge(); const tree = JSON.parse(b.treeJSON());
    const tx = n => { const p = n.props || {}; return [p.text, p.html].filter(x => typeof x === 'string').join(' ').replace(/<[^>]+>/g, '').concat(' ', (n.children || []).map(tx).join(' ')).replace(/\s+/g, ' ').trim(); };
    for (const o of mine) {
      const n = await PGD.frag(o.html); PGD.mergeAll({ type: 'root', props: {}, children: n }); const rows = []; (function w(k) { (k || []).forEach(x => { if ((x.props || {}).tag === 'tr') rows.push(x); else w(x.children); }); })(n);
      let c = 0; const first = tx(rows[0]).slice(0, 30);
      (function w(k) { const L = k.children || []; for (let i = 0; i < L.length; i++) { if ((L[i].props || {}).tag === 'tr' && tx((L[i].children || [])[0] || {}) === o.text) { if (L.some(r => tx(r).startsWith(first))) { log.push('HAS row ' + first); return; } L.splice(i + 1, 0, ...rows); c++; return; } w(L[i]); } })(tree);
      log.push((c === 1 ? '' : 'MISS ') + 'row+ ' + o.text + ' x' + c + ' (' + rows.length + ')');
    }
    if (!opts.dry) b.apply(tree); return log;
  };
})();
