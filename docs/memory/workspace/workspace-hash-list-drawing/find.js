// Moves the open find tip's own inputs and buttons into a bar along the top of the writing box.
// window.__findState: bar | replace | none. The fields, the count and the marks in the text are the product's.
(() => {
    const state = window.__findState || 'bar';
    const tip = document.querySelector('.ws-find-tip');
    const comp = document.querySelector('.ws-composer');
    if (!tip || !comp) { return 'no tip'; }
    const ins = tip.querySelectorAll('input.pg-input');
    const count = tip.querySelector('.ws-find-count');
    const btn = tip.querySelectorAll('.pg-icon-button');
    const rep = tip.querySelectorAll('.pg-button');
    const el = (tag, cls, html) => { const n = document.createElement(tag); n.className = cls; if (html) { n.innerHTML = html; } return n; };

    const wrap = el('div', 'ws-find-bar');
    wrap.setAttribute('role', 'search');
    const bar = el('div', 'ws-find-row');
    wrap.appendChild(bar);
    const field = el('div', 'ws-find-field');
    field.appendChild(el('i', 'bi bi-search'));
    field.appendChild(ins[0]);
    field.appendChild(count);
    bar.appendChild(field);
    if (state === 'none') {
        count.textContent = 'Eşleşme yok';
        btn[0].disabled = true; btn[1].disabled = true;
    }
    bar.appendChild(btn[0]);
    bar.appendChild(btn[1]);
    const cs = el('button', 'pg-icon-button pg-icon-button-sm', '<i class="bi bi-alphabet-uppercase" aria-hidden="true"></i>');
    cs.type = 'button'; cs.title = 'Büyük/küçük harf eşleşsin'; cs.setAttribute('aria-pressed', 'false');
    bar.appendChild(cs);
    bar.appendChild(el('span', 'ws-find-rule'));
    if (state === 'none') {
        const all = el('button', 'pg-button pg-button-quiet pg-button-sm ws-find-all', '<i class="bi bi-search" aria-hidden="true"></i>#genel içinde arayın');
        all.type = 'button';
        bar.appendChild(all);
    }
    const open = el('button', 'pg-button pg-button-quiet pg-button-sm ws-find-open' + (state === 'replace' ? ' active' : ''), '<i class="bi bi-arrow-left-right" aria-hidden="true"></i><span class="ws-find-word">Değiştir</span>');
    open.type = 'button'; open.setAttribute('aria-expanded', state === 'replace' ? 'true' : 'false');
    bar.appendChild(open);
    bar.appendChild(btn[2]);
    comp.insertBefore(wrap, comp.firstChild);

    if (state === 'replace') {
        const two = el('div', 'ws-find-row');
        const f2 = el('div', 'ws-find-field');
        ins[1].value = 'bardak';
        f2.appendChild(el('i', 'bi bi-arrow-return-right'));
        f2.appendChild(ins[1]);
        two.appendChild(f2);
        two.appendChild(rep[0]);
        two.appendChild(rep[1]);
        wrap.appendChild(two);
    }
    tip.remove();
    const c = comp.getBoundingClientRect();
    return { composer: [Math.round(c.left), Math.round(c.top), Math.round(c.width), Math.round(c.height)], display: getComputedStyle(comp).display };
})()
