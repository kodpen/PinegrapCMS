# Page cache, two visitors
Throwaway sandbox only: it makes databases `pg_t_*` and servers on 127.0.0.1 (store 9101, market 9102). No request leaves the machine.
1. Join the heads in a worktree, then `bash start.sh <worktree>`. The work folder is `$PGTV_WORK` (default `/tmp/pgtv`); keep the variable set for every script.
2. A new head: `ln -sfn <worktree> $W/join && bash code.sh join`. Setting: `bash on.sh <site> <ttl> <forms 1|0> <captcha 0|1>`.
3. In `$W/t`, with `NODE_PATH=$(npm root -g)`: `python3 X.py`, `node X.js [part of a test's name]`. One script a site at a time: several empty the cache.
4. Bytes: `c_cross` visitors in every order; `f_price` currency, offer, account price; `g_copy` staff, hosts, https, odd cookies; `n_lang` languages; `q_aud` audience conditions; `z_exp` A/B test; `r_stale` saves, end of day, shop off, redirects; `u_csrf` posts from elsewhere; `o_captcha` the built-in question.
5. The address: `e_values` what it answers; `m_limits` cost, crowds, limits; `zb` one shared address; `s_proxy` nginx in front (`nginx -c $W/ng/nginx.conf` first).
6. Browser: `h_cart` Add to Cart; `i_forms`, `l_more` site forms, steps, quiz; `j_bf`, `k_badge`, `za` Back; `hk` what Back brings back; `p_consent` cookie notice; `v_plain` plain http (set market's `config.hostname` to `shop.test:9102` for it).
7. Figures: `bash mkall.sh 9200 <template> ...` for more sites (`PGTV_WORKERS=2 PGTV_OPCACHE=96`), then `bash measure.sh <label> <forms> <captcha>`; `w_consent_fig.py 1.a1.m1` for a visitor who answered; `y_all.py` scans every copy.
8. `x_sub.py`: a site in a subfolder (link `sites/bikeshop` to `sub/shop1`, serve `sub` with `sub/router.php` on 9701, set its hostname).
