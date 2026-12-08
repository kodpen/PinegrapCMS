(function () {
    var q = function (s, r) { return Array.from((r || document).querySelectorAll(s)); };
    q('.pg-list-table-grid td[data-pg-col="actions"] .btn').forEach(function (b) {
        b.className = 'pg-icon-button pg-icon-button-sm';
        q('.badge', b).forEach(function (x) { x.remove(); });
    });
    q('.pg-list-table-grid > tbody > tr > td a[data-pg-open]').forEach(function (a) {
        a.classList.add('pg-link-body-emphasis', 'text-decoration-none');
    });
    q('.pg-list-table-actions .btn').forEach(function (b) {
        var deleting = b.classList.contains('theme-danger');
        b.className = 'pg-button pg-button-ghost pg-button-sm' + (deleting ? ' is-deleting' : '');
    });
    window.pgDrawDetails = function () {
        var body = document.querySelector('.pg-list-table-details-body');
        if (!body) { return 'no panel'; }
        var title = body.querySelector('.pg-list-table-details-title');
        var acts = body.querySelector('.pg-list-table-details-actions');
        if (title && acts) {
            title.after(acts);
            q('a, button', acts).forEach(function (b) {
                var name = b.getAttribute('aria-label') || b.getAttribute('title') || b.getAttribute('data-bs-title') || b.getAttribute('data-bs-original-title') || '';
                b.className = 'pg-button pg-button-sm';
                q('.badge', b).forEach(function (x) { x.remove(); });
                if (name && !b.querySelector('.pg-btn-label')) {
                    var s = document.createElement('span');
                    s.className = 'pg-btn-label';
                    s.textContent = name;
                    b.appendChild(s);
                }
            });
        }
        var dl = body.querySelector('dl');
        var more = body.querySelector('dd.pg-list-table-details-more');
        if (dl && more) {
            var dd = more.previousElementSibling, dt = dd ? dd.previousElementSibling : null;
            var sec = document.createElement('div');
            sec.className = 'pg-list-table-details-seo';
            var h = document.createElement('div');
            h.className = 'pg-group-label';
            h.textContent = 'SEO';
            sec.appendChild(h);
            var box = document.createElement('div');
            while (more.firstChild) { box.appendChild(more.firstChild); }
            sec.appendChild(box);
            more.remove();
            if (dt && dd && dt.tagName === 'DT') { dt.remove(); dd.remove(); }
            body.appendChild(sec);
        }
        return 'drawn';
    };
})();
