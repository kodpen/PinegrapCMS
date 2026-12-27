from lib import *
import sys
S='store'
def member(mail,first,last,port=9101,mark='MRK'):
    C=V('C '+first,port);r=C.go('/register');f=form(r.body,'registration_entrance');d=f['d']
    d.update(first_name=first,last_name=last,email=mail,password='Kx9!vbnQ2zR7',password_verify='Kx9!vbnQ2zR7')
    if 'email_verify' in d: d['email_verify']=mail
    time.sleep(3.2)
    r=C.post('/pinegrap/registration_entrance.php',d);x=C.follow(r)
    C.marks|={mail,first,last}
    return C,r,x
if __name__=='__main__':
    C,r,x=member('cmember%d@member.test'%int(time.time()),'Cfirstmark','Clastmark')
    print(r.status,r.loc,x.status,x.cache,'Cfirstmark' in x.body, C.jar); print(re.sub(r'\s+',' ',re.sub(r'<script.*?</script>|<[^>]+>',' ',x.body,flags=re.S))[:600])
