from lib import *
import collections
S='market';P=9102
sql(S,"UPDATE config SET waf_enabled=1,waf_mode='block',waf_trusted_proxies='127.0.0.1';TRUNCATE waf_rate")
for tag,ip,touch in (('each page read and its form touched (page + values)','51.15.20.41',1),('page read alone','51.15.20.42',0)):
    while time.time()%60>20: time.sleep(1)
    H={'X-Forwarded-For':ip};st=collections.Counter();first=None
    for i in range(170):
        v=V('p%d'%i,P);r=v.get('/about',headers=H);st['page',r.status]+=1
        if r.status!=200 and first is None: first=i
        if touch: st['values',v.values('form:34',headers=H).status]+=1
    print(tag,dict(st),'first refused page: person',first, sql(S,"SELECT * FROM waf_rate ORDER BY 2 DESC LIMIT 3"))
sql(S,"UPDATE config SET waf_mode='monitor',waf_trusted_proxies='';TRUNCATE waf_rate;DELETE FROM banned_ip_addresses")
