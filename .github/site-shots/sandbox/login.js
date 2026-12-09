const { chromium } = require('playwright');
const BASE='http://127.0.0.1:8000';
(async()=>{const b=await chromium.launch();const c=await b.newContext({viewport:{width:1440,height:900}});const p=await c.newPage();
await p.goto(BASE+'/pinegrap/',{waitUntil:'domcontentloaded'});await p.fill('#email_address','admin');await p.fill('#password','sandbox-admin');
await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),p.click('input[type=submit]')]);console.log(p.url());
await c.storageState({path:__dirname+'/state.json'});await b.close();})();
