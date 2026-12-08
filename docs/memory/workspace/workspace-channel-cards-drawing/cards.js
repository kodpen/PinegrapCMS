(() => {
    const el = (tag, cls, html) => { const n = document.createElement(tag); if (cls) { n.className = cls; } if (html !== undefined) { n.innerHTML = html; } return n; };
    const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const txt = n => n ? n.textContent.trim().replace(/\s+/g, ' ') : '';
    // A foot button: the look's small button with an icon and a short word; the full label is its name and tooltip.
    const btn = (icon, words, full, look) => { const b = el('button', 'pg-button pg-button-sm ' + look, '<i class="bi ' + icon + '" aria-hidden="true"></i>' + esc(words)); b.type = 'button'; b.title = full; b.setAttribute('aria-label', full); return b; };
    const more = () => { const m = el('button', 'pg-icon-button pg-icon-button-sm', '<i class="bi bi-three-dots" aria-hidden="true"></i>'); m.type = 'button'; m.title = 'Diğer işlemler'; m.setAttribute('aria-label', 'Diğer işlemler'); return m; };
    const head = (icon, heading) => { const h = el('div', 'pg-draw-head', '<span class="pg-draw-tile"><i class="bi ' + icon + '" aria-hidden="true"></i></span>'); const box = el('div', 'pg-draw-heading'); h.appendChild(box); heading(box, h); return h; };

    // E-mail: subject and sender as the head, the warning a line of the card, the words, one foot line. No fields:
    // the status is a pill that opens the status and assignee menu.
    document.querySelectorAll('.ws-mail-card').forEach(card => {
        const msg = card.closest('.ws-msg');
        const subject = card.querySelector('.ws-mail-card-subject'), from = txt(card.querySelector('.ws-mail-card-from'));
        const warn = msg ? txt(msg.querySelector('.ws-msg-meta .ws-mail-card-kind')) : '';
        card.insertBefore(head('bi-envelope', box => {
            if (subject) { box.appendChild(subject); }
            box.appendChild(el('div', 'pg-draw-sub', '<span>' + esc(from) + '</span>'));
            if (warn) { box.appendChild(el('div', 'pg-draw-warn', '<i class="bi bi-exclamation-triangle" aria-hidden="true"></i>' + esc(warn))); }
        }), card.firstChild);
        const foot = card.querySelector('.ws-mail-foot');
        if (foot) {
            const state = foot.querySelector('.ws-mail-foot-select');
            const row = el('div', 'pg-draw-foot');
            row.appendChild(btn('bi-reply', 'Yanıtla', 'E-postayla yanıtla', 'pg-button-quiet'));
            row.appendChild(btn('bi-envelope-open', 'Aç', 'E-postayı aç', 'pg-button-ghost'));
            const pill = el('button', 'pg-pill pg-draw-open pg-draw-push', esc(state ? state.options[state.selectedIndex].text : '') + '<i class="bi bi-chevron-down" aria-hidden="true"></i>');
            pill.type = 'button'; pill.title = 'Durum ve atanan'; row.appendChild(pill);
            row.appendChild(more());
            card.appendChild(row);
        }
    });

    // Poll.
    document.querySelectorAll('.ws-poll').forEach(poll => {
        const when = txt(poll.querySelector('.ws-poll-when')), count = txt(poll.querySelector('.ws-poll-foot > .ws-grow'));
        poll.insertBefore(head('bi-bar-chart-line', box => {
            box.appendChild(el('div', 'pg-draw-title', 'Oylama'));
            box.appendChild(el('div', 'pg-draw-sub', '<span>' + esc(when) + '</span>'));
        }), poll.firstChild);
        const row = el('div', 'pg-draw-foot');
        row.appendChild(el('span', 'pg-draw-count', esc(count)));
        row.appendChild(btn('bi-lock', 'Kapat', 'Oylamayı kapat', 'pg-button-ghost'));
        row.appendChild(more());
        poll.appendChild(row);
    });

    // Approval: Approve is the one filled button of the channel's cards, since the card waits for a decision.
    document.querySelectorAll('.ws-approval').forEach(box => {
        const tag = txt(box.querySelector('.ws-approval-tag')), asker = txt(box.querySelector('.ws-approval-asker')), count = txt(box.querySelector('.ws-approval-foot > .ws-grow'));
        box.insertBefore(head('bi-patch-question', b => {
            b.appendChild(el('div', 'pg-draw-title', 'Onay isteği'));
            b.appendChild(el('div', 'pg-draw-sub', '<span>' + esc(asker + ' · ' + tag) + '</span>'));
            b.appendChild(el('div', 'pg-draw-sub', '<span>' + esc(count) + '</span>'));
        }), box.firstChild);
        const row = el('div', 'pg-draw-foot pg-draw-foot-even');
        row.appendChild(btn('bi-check2', 'Onayla', 'Onayla', 'pg-button-fill'));
        row.appendChild(btn('bi-x-lg', 'Reddet', 'Reddet', 'pg-button-quiet'));
        row.appendChild(more());
        box.appendChild(row);
    });

    // Task.
    document.querySelectorAll('.ws-task-card').forEach(card => {
        const num = txt(card.querySelector('.ws-task-number')), status = txt(card.querySelector('.ws-task-status')), prio = txt(card.querySelector('.ws-task-priority')), title = txt(card.querySelector('.ws-task-card-title'));
        const meta = card.querySelector('.ws-task-card-meta'), people = card.querySelector('.ws-task-card-people');
        card.insertBefore(head('bi-check2-square', box => {
            box.appendChild(el('div', 'pg-draw-title', '<span class="pg-draw-num">' + esc(num) + '</span>' + esc(title)));
            const sub = el('div', 'pg-draw-sub'); if (meta) { sub.appendChild(meta); } if (people) { sub.appendChild(people); } box.appendChild(sub);
        }), card.firstChild);
        card.appendChild(el('div', 'pg-draw-pills', (status ? '<span class="pg-pill pg-draw-plain">' + esc(status) + '</span>' : '') + (prio ? '<span class="pg-pill pg-draw-high">' + esc(prio) + '</span>' : '')));
        const row = el('div', 'pg-draw-foot');
        row.appendChild(btn('bi-play-circle', 'Başla', 'İşe başla', 'pg-button-quiet'));
        row.appendChild(btn('bi-check2-circle', 'Bitti', 'Bitti olarak işaretle', 'pg-button-ghost'));
        const open = btn('bi-box-arrow-up-right', 'Aç', 'Görevi aç', 'pg-button-ghost'); open.classList.add('pg-draw-push'); row.appendChild(open);
        card.appendChild(row);
        const pills = card.querySelector('.pg-draw-pills'); pills.style.marginBottom = '0';
    });
    const msgs = document.querySelectorAll('.ws-msg'); const last = msgs[msgs.length - 1];
    return { bottom: last ? Math.round(last.getBoundingClientRect().bottom) : 0, page: document.documentElement.scrollWidth, view: innerWidth };
})()
