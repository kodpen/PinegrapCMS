#!/usr/bin/env node
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Takes the README's pictures on a sandbox (tools/setup_sandbox.sh) filled by
 * tools/showcase/seed.php and writes them to .github/readme/ as WebP: design
 * templates as sites of their own, the Studio with a template open, panel
 * screens in the light colour scheme, the Artifact Canvas, phones. Each is set in
 * a window or a phone frame on a clear ground, so it sits on GitHub's light and
 * dark page alike; the showpieces stand in perspective with solids around them.
 *
 * Usage:  node tools/showcase/readme_pictures.js [options]
 *   --base=URL       instance (default: http://127.0.0.1:8000)
 *   --shots=DIR      where the raw pictures go (default: $TMPDIR/pinegrap-readme)
 *   --only=a,b       only these steps: sites, canvas, panel, compose
 *                    (canvas fills a phone with a picture of sites)
 *   --picture=a,b    compose writes only these pictures, the others stay
 *   --assistant=N    the Workspace channel whose last answer the assistant
 *                    picture shows (default: 2, #orders-desk)
 *
 * Needs Playwright with Chromium (require('playwright')) and ffmpeg with
 * libwebp for the moving template tour.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require('playwright');
const { signIn } = require('../screenshots/sign_in.js');

const ROOT = path.resolve(__dirname, '../..');
const OUT = path.join(ROOT, '.github/readme');
const TEMPLATES = path.join(ROOT, 'pinegrap/includes/design_templates/index.json');

const args = {};
process.argv.slice(2).forEach(a => {
    const m = a.match(/^--([a-z]+)=(.*)$/);
    if (!m) throw new Error('Unknown option: ' + a);
    args[m[1]] = m[2];
});
const BASE = args.base || 'http://127.0.0.1:8000';
const SHOTS = args.shots || path.join(os.tmpdir(), 'pinegrap-readme');
const STEPS = (args.only || 'sites,canvas,panel,compose').split(',');
const PICTURES = args.picture ? args.picture.split(',') : null;
// The tour and its still are made together.
if (PICTURES && PICTURES.includes('templates-tour')) PICTURES.push('templates-tour-still');
const CHANNEL = parseInt(args.assistant || '2', 10);

const DESKTOP = { width: 1440, height: 900 };
const PHONE = { width: 393, height: 852 };

// The name each template wears in its picture: a template says the site's
// own name, and one name on twenty sites would read as one site.
const SITES = {
    cafe: 'Copper Kettle', architecture: 'Halden Studio', store: 'Northwind & Oak', travel: 'Farway Travel',
    gallery: 'Meridian Gallery', events: 'Assembly', market: 'Greenlane Market', hotel: 'Hotel Miravel',
    portfolio: 'Ines Marlow', magazine: 'Longform', theatre: 'Lantern Theatre', library: 'Eastgate Library',
    wedding: 'Clara & Jonas', courses: 'Brightpath', podcast: 'Night Signal', photo: 'Aperture North',
    news: 'The Daily Ledger', charity: 'Open Hands', music: 'The Tidelines', realestate: 'Keystone Homes'
};
const WALL = [
    ['magazine', 'cafe', 'events', 'gallery'],
    ['architecture', 'theatre', 'market', 'courses'],
    ['travel', 'library', 'podcast', 'store'],
    ['photo', 'news', 'charity', 'portfolio']
];
const TOUR = ['cafe', 'events', 'gallery', 'market', 'theatre', 'travel'];
// The ready duties of Site keeper: its icon, its name, how often it is done.
const DUTIES = [
    ['activity', 'Watch the site', 'Every hour'], ['shield-check', 'Watch security', 'Every hour'],
    ['sunrise', 'Daily digest', 'Every morning'], ['pencil-square', 'Write a blog post', 'Every week'],
    ['bag-check', 'Follow the orders', 'On every new order'], ['tags', 'Keep the catalogue right', 'Every week'],
    ['chat-heart', 'Answer the comments', 'On every new comment'], ['stars', 'Keep the site tidy', 'Every week']
];
// One matter the keeper follows by a wake it sets itself: when, what, the note.
const WAKES = [
    ['bag', '#ef5c4e', 'Monday 09:00', 'A new order wakes it', 'Order 1042 is not paid yet.'],
    ['alarm', '#8b4dff', 'Monday 09:01', 'It sets its own alarm', 'Tomorrow 10:00: is 1042 paid?'],
    ['search', '#2f7bff', 'Tuesday 10:00', 'It wakes and looks again', 'Still unpaid after a day.'],
    ['envelope-check', '#0fa67a', 'Tuesday 10:01', 'It writes to you', 'And looks again on Friday.']
];
const PHONE_SITES = ['cafe', 'store', 'travel'];

// The canvas's own designs: the one opened in it, and the cards beside it.
const CANVAS_DESIGN = 'announce-app-launch';
const CANVAS_CARDS = ['story-blobs', 'sale-curved-badge', 'post-highlight-headline', 'announce-big-type'];

// Panel screens in a window of their own, and on a phone.
const SCREENS = {
    dashboard: 'welcome.php',
    workspace: 'workspace.php?channel=1',
    orders: 'view_orders.php',
    'erp-dashboard': 'erp_dashboard.php',
    'workspace-board': 'workspace_board.php?channel=1'
};
const PHONE_SCREENS = { dashboard: 'welcome.php', workspace: 'workspace.php?channel=1' };
const GOALS = [
    { name: 'Orders this month', metric: 'orders', target: 150, span: 'month' },
    { name: 'Visits this month', metric: 'visits', target: 10000, span: 'month' },
    { name: 'Tasks done this week', metric: 'tasks_done', target: 5, span: 'week' }
];

// The tours and the panel's own notices stay away, as in shoot.js.
const NO_TOUR = fs.readFileSync(path.join(ROOT, 'tools/screenshots/shoot.js'), 'utf8')
    .match(/const NO_TOUR_SCRIPT = `([\s\S]*?)`;/)[1];

const shot = name => path.join(SHOTS, name + '.png');

/** Runs the jobs, at most `width` at a time. */
async function pool(jobs, width) {
    let next = 0;
    await Promise.all(Array.from({ length: width }, async () => {
        while (next < jobs.length) await jobs[next++]();
    }));
}

/** A signed-in browser context in one colour scheme. */
async function context(browser, theme, viewport, phone) {
    const ctx = await browser.newContext({
        viewport, deviceScaleFactor: 2, colorScheme: theme, locale: 'en-US',
        reducedMotion: 'reduce', isMobile: !!phone, hasTouch: !!phone
    });
    await ctx.addInitScript(NO_TOUR);
    await ctx.addInitScript(`localStorage.setItem('pinegrap backend color scheme', '${theme}')`);
    const page = await ctx.newPage();
    await signIn(page, BASE);
    await page.close();
    return ctx;
}

async function open(ctx, address, wait = 900) {
    const page = await ctx.newPage();
    const answer = await page.goto(BASE + '/pinegrap/' + address, { waitUntil: 'load', timeout: 60000 });
    if (!answer.ok()) throw new Error(address + ' answered ' + answer.status());
    await page.waitForLoadState('networkidle', { timeout: 6000 }).catch(() => {});
    await page.waitForTimeout(wait);
    return page;
}

/** The address of a template with its own first look and palette. */
function templateQuery(key) {
    const all = JSON.parse(fs.readFileSync(TEMPLATES, 'utf8'));
    const template = (all.templates || all)['pinegrap-' + key];
    if (!template) throw new Error('No design template: ' + key);
    return `template=pinegrap-${key}&look=${(template.looks || [''])[0]}&palette=${(template.palettes || [''])[0]}`;
}

/** Puts the site's name on a page that carries the instance's. */
function wearName(name) {
    const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    for (let node; (node = walk.nextNode());) {
        node.nodeValue = node.nodeValue.replace(/Our Organization|Northwind & Oak/g, name);
    }
}

async function shootSites(browser) {
    const wide = await context(browser, 'light', DESKTOP);
    const phone = await context(browser, 'light', PHONE, true);
    const job = (ctx, key, name) => async () => {
        const page = await open(ctx, 'design_preview.php?' + templateQuery(key), 300);
        await page.evaluate(wearName, SITES[key]);
        await page.screenshot({ path: shot(name) });
        await page.close();
    };
    await pool([
        ...Object.keys(SITES).map(key => job(wide, key, 'site-' + key)),
        ...PHONE_SITES.map(key => job(phone, key, 'phone-' + key))
    ], 4);
    await wide.close();
    await phone.close();
}

/** The Studio with the café template open and its heading chosen. */
async function shootEditor(browser) {
    const ctx = await context(browser, 'light', { width: 1728, height: 1080 });
    const page = await open(ctx, 'add_system_style.php?start=template&' + templateQuery('cafe'), 1500);
    await page.getByText('Preparing your design').waitFor({ state: 'hidden', timeout: 30000 }).catch(() => {});
    await page.waitForTimeout(600);
    for (const frame of page.frames()) {
        const heading = frame.locator('h1').first();
        if (await heading.count() && await heading.isVisible()) {
            await frame.evaluate(wearName, SITES.cafe).catch(() => {});
            await heading.click();
            break;
        }
    }
    // The first visit's own cards: the tour, the hint line, the "ready" note.
    await page.addStyleTag({ content: '.sd-tour-card,.toast{display:none!important}' });
    await page.locator('.sd-cgb-got').first().click({ timeout: 2500 }).catch(() => {});
    await page.waitForTimeout(900);
    await page.screenshot({ path: shot('editor') });
    await ctx.close();
}

/**
 * A phone picture as a phone shows it: the time and the battery in a strip of
 * the page's own colour over it and a strip for the home line under it, so no
 * button of the page stands in a round corner or behind the camera.
 */
async function safeScreen(page, name) {
    const png = 'data:image/png;base64,' + fs.readFileSync(shot(name)).toString('base64');
    return page.evaluate(async ([data, k]) => {
        const image = new Image();
        image.src = data;
        await image.decode();
        const canvas = document.createElement('canvas'), top = 52 * k, foot = 26 * k;
        canvas.width = image.width;
        canvas.height = image.height;
        const pen = canvas.getContext('2d', { willReadFrequently: true });
        const last = canvas.height - top - foot;
        pen.drawImage(image, 0, top);
        const colourAt = y => Array.from(pen.getImageData(2 * k, y, 1, 1).data).slice(0, 3);
        const head = colourAt(top + 2 * k), base = colourAt(top + last - 2 * k);
        const ink = c => (c[0] * .3 + c[1] * .6 + c[2] * .1 > 140 ? '#14161c' : '#ffffff');
        pen.fillStyle = `rgb(${head})`;
        pen.fillRect(0, 0, canvas.width, top + 1);
        pen.fillStyle = `rgb(${base})`;
        pen.fillRect(0, top + last, canvas.width, foot);
        pen.fillStyle = pen.strokeStyle = ink(head);
        pen.font = `600 ${16 * k}px Inter, "Helvetica Neue", Arial, sans-serif`;
        pen.textBaseline = 'middle';
        pen.fillText('9:41', 46 * k, 28 * k);
        const right = canvas.width - 44 * k;
        [4, 6.5, 9, 11.5].forEach((h, i) => {
            pen.beginPath();
            pen.roundRect(right - (58 - i * 5) * k, (34 - h) * k, 3.4 * k, h * k, k);
            pen.fill();
        });
        pen.lineWidth = 1.2 * k;
        pen.beginPath();
        pen.roundRect(right - 30 * k, 22 * k, 25 * k, 12 * k, 3.6 * k);
        pen.stroke();
        pen.beginPath();
        pen.roundRect(right - 28 * k, 24 * k, 18 * k, 8 * k, 2 * k);
        pen.roundRect(right - 3.4 * k, 26 * k, 2 * k, 4 * k, k);
        pen.fill();
        pen.fillStyle = ink(base);
        pen.beginPath();
        pen.roundRect(canvas.width / 2 - 66 * k, canvas.height - 13 * k, 132 * k, 5 * k, 2.5 * k);
        pen.fill();
        return canvas.toDataURL('image/png');
    }, [png, 2]);
}

/** The Artifact Canvas with a ready design open, its phone filled with a site. */
async function shootCanvas(browser) {
    const ctx = await context(browser, 'light', DESKTOP);
    const page = await open(ctx, 'view_folders.php');
    const screen = await safeScreen(page, 'phone-cafe');
    await page.evaluate(() => {
        window.pgImageEditor.open({
            blank: { width: 1080, height: 1350, background: '#ffffff' }, theme: 'light', fullscreen: true,
            save: { mode: 'new', folderId: 1, name: 'App launch' }
        });
    });
    await page.locator('.pgie-starthead').click();
    await page.locator(`[data-design="${CANVAS_DESIGN}"]`).click();
    await page.waitForTimeout(2500);
    // The designs beside it are the dialog's own drawings, drawn large.
    for (const id of CANVAS_CARDS) {
        await page.evaluate(key => {
            const card = document.querySelector(`[data-design="${key}"] svg`).cloneNode(true);
            const [, , w, h] = card.getAttribute('viewBox').split(' ').map(Number);
            card.id = 'readme-card';
            card.style.cssText = `position:fixed;left:0;top:0;z-index:99;width:${Math.round(w * 800 / h)}px;height:800px;max-width:none;max-height:none`;
            document.querySelector('.pgie-dialog').appendChild(card);
        }, id);
        await page.waitForTimeout(150);
        await page.locator('#readme-card').screenshot({ path: shot('card-' + id) });
        await page.evaluate(() => document.getElementById('readme-card').remove());
    }
    await page.locator('.pgie-dialog').getByRole('button', { name: 'Create', exact: true }).click();
    await page.waitForTimeout(1200);
    const stage = await page.locator('.pgie-stage').first().boundingBox();
    await page.evaluate(async ([data, x, y]) => {
        const files = new DataTransfer();
        files.items.add(new File([await (await fetch(data)).blob()], 'site.png', { type: 'image/png' }));
        const target = document.elementFromPoint(x, y);
        ['dragenter', 'dragover', 'drop'].forEach(type => target.dispatchEvent(new DragEvent(type,
            { bubbles: true, cancelable: true, dataTransfer: files, clientX: x, clientY: y })));
    }, [screen, stage.x + stage.width * 0.62, stage.y + stage.height * 0.5]);
    await page.waitForTimeout(1800);
    await page.screenshot({ path: shot('canvas') });
    await ctx.close();
}

async function setGoals(ctx) {
    const page = await open(ctx, 'welcome.php');
    const answer = await page.evaluate(async goals => {
        const token = window.software_token || (document.querySelector('[name="token"]') || {}).value || '';
        const reply = await fetch('api.php', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'dashboard_personal_save', token, part: 'goals', value: goals })
        });
        return reply.json();
    }, GOALS);
    if (answer.status !== 'success') throw new Error('The goals were not saved: ' + answer.message);
    await page.close();
}

async function shootPanel(browser) {
    const wide = await context(browser, 'light', DESKTOP);
    const phone = await context(browser, 'light', PHONE, true);
    await setGoals(wide);
    const job = (ctx, address, name) => async () => {
        const page = await open(ctx, address);
        await page.screenshot({ path: shot(name) });
        await page.close();
    };
    await pool([
        ...Object.entries(SCREENS).map(([name, address]) => job(wide, address, name)),
        ...Object.entries(PHONE_SCREENS).map(([name, address]) => job(phone, address, 'phone-' + name)),
        job(wide, 'workspace.php?channel=' + CHANNEL, 'answer')
    ], 2);
    // The Assistant column stays open for the session, so it comes last.
    const page = await open(wide, 'welcome.php#assistant', 800);
    await page.setViewportSize({ width: DESKTOP.width, height: 720 });
    await page.waitForTimeout(700);
    await page.locator('.pg-assistant').first().screenshot({ path: shot('column') });
    await wide.close();
    await phone.close();
}

const img = name => 'data:image/png;base64,' + fs.readFileSync(shot(name)).toString('base64');

const STYLE = `
*{box-sizing:border-box;margin:0}body{background:none;width:max-content}
#stage{position:relative;overflow:hidden}#stage.ground{border-radius:28px}
.win{position:absolute;border-radius:14px;overflow:hidden;background:#15171c;border:1px solid rgba(128,136,160,.38);box-shadow:0 28px 60px -18px rgba(8,10,28,.55)}
.win img{display:block;width:100%}
.bar{height:30px;display:flex;align-items:center;gap:7px;padding:0 13px;background:#1d2027}
.bar i{width:10px;height:10px;border-radius:50%;background:#ff5f57}.bar i+i{background:#febc2e}.bar i+i+i{background:#28c840}
.light .win:not(.dark) .bar{background:#e9ebf0}
.phone,.phone *{transform-style:preserve-3d}.phone{position:absolute;aspect-ratio:409/868}
.phone u{position:absolute;inset:0;border-radius:15.5%/7.3%;background:linear-gradient(100deg,#8d93a3,#4b505e 30%,#2b2f3a 60%,#747a8b)}
.phone b{position:absolute;inset:0;border-radius:15.5%/7.3%;background:#0a0b0f;box-shadow:inset 0 0 0 1.5px rgba(196,203,222,.55)}
.phone s{position:absolute;inset:6% 2% -5%;border-radius:20%/10%;background:rgba(4,4,20,.6);filter:blur(26px);transform:translateZ(-60px)}
.phone span{position:absolute;inset:1.25% 2.6%;border-radius:13.4%/6.2%;overflow:hidden;background:#fff;transform:translateZ(.4px)}
.phone span img{display:block;width:100%;height:100%;object-fit:cover}
.phone em{position:absolute;left:36%;width:28%;top:2.9%;height:3.3%;border-radius:99px;background:#050507;transform:translateZ(.8px)}
.scene{position:absolute;inset:0;perspective:2200px}
.duty{position:absolute;width:336px;height:92px;display:flex;align-items:center;gap:16px;padding:0 20px;border-radius:22px;font-family:Inter,"Helvetica Neue",Arial,sans-serif;color:#14172a;background:linear-gradient(160deg,#fff,#e8ebfa);box-shadow:0 1px #c3c9e2,0 2px #b5bcd8,0 3px #a7aecd,0 4px #989fc1,0 5px #8a91b4,0 6px #7b82a7,0 34px 44px -8px rgba(5,5,30,.65)}
.duty i{flex:none;width:52px;height:52px;border-radius:16px;display:grid;place-items:center;color:#fff;font-size:25px;box-shadow:inset 0 2px 1px rgba(255,255,255,.45),inset 0 -3px 4px rgba(0,0,0,.18)}
.duty h4{font-size:19px;font-weight:650;letter-spacing:-.01em;white-space:nowrap}.duty p{font-size:15px;color:#5b6180;margin-top:3px}
.wake{position:absolute;width:296px;height:222px;padding:24px 24px;border-radius:26px;font-family:Inter,"Helvetica Neue",Arial,sans-serif;color:#14172a;background:linear-gradient(160deg,#fff,#e8ebfa);box-shadow:0 1px #c3c9e2,0 2px #b5bcd8,0 3px #a7aecd,0 4px #989fc1,0 5px #8a91b4,0 6px #7b82a7,0 7px #6f769c,0 40px 50px -8px rgba(5,5,30,.65)}
.wake i{width:62px;height:62px;border-radius:19px;display:grid;place-items:center;color:#fff;font-size:30px;box-shadow:inset 0 2px 1px rgba(255,255,255,.45),inset 0 -3px 4px rgba(0,0,0,.18)}
.wake small{display:block;margin-top:18px;font-size:16px;font-weight:600;color:#6a55d8}.wake h4{font-size:21px;font-weight:650;letter-spacing:-.015em;margin-top:5px;white-space:nowrap}.wake p{font-size:16px;color:#5b6180;margin-top:8px;white-space:nowrap}
.wake.own{background:linear-gradient(160deg,#fff,#e4dcff);outline:4px solid rgba(188,160,255,.9);outline-offset:5px}
.path{position:absolute;inset:0;width:100%;height:100%}
.orbit{position:absolute;left:300px;top:20px;width:800px;height:560px;border:2px solid rgba(255,255,255,.2);border-radius:50%;transform:rotateX(62deg)}
.keeper{position:absolute;left:580px;top:176px;width:240px;height:240px;border-radius:62px;overflow:hidden;box-shadow:0 0 0 5px rgba(255,255,255,.85),0 0 90px 16px rgba(130,120,255,.65),0 40px 60px -10px rgba(4,4,28,.8)}
.keeper img{width:100%;height:100%;object-fit:cover;display:block}
.solid{position:absolute}.card{position:absolute;border-radius:14px;box-shadow:0 30px 50px -14px rgba(6,6,30,.7)}
.glow{position:absolute;inset:0;border-radius:28px;background:radial-gradient(70% 90% at 12% 8%,#3b6cff 0,transparent 60%),radial-gradient(60% 80% at 92% 18%,#b65cff 0,transparent 62%),radial-gradient(80% 80% at 60% 110%,#19c3c9 0,transparent 60%),#1a1440}
.wall{position:absolute;display:grid;grid-template-columns:repeat(4,1fr);gap:26px;transform:rotateX(46deg) rotateZ(-28deg);transform-style:preserve-3d}
.wall div{display:grid;gap:26px;align-content:start}.wall div:nth-child(even){transform:translateZ(46px)}
.wall div:nth-child(2){margin-top:110px}.wall div:nth-child(3){margin-top:420px}.wall div:nth-child(4){margin-top:560px}
.wall img{display:block;width:100%;border-radius:12px;box-shadow:-1px 1px #c9cedd,-2px 2px #b9bfd1,-3px 3px #a6adc2,-4px 4px #9299b0,-5px 5px #7d849c,-34px 44px 44px -6px rgba(6,6,24,.6)}`;

const win = (name, x, y, width, extra = '') =>
    `<div class="win${name === 'editor' ? ' dark' : ''}" style="left:${x}px;top:${y}px;width:${width}px;${extra}"><div class="bar"><i></i><i></i><i></i></div><img src="${img(name)}"></div>`;
// The slices behind the front give the body its thickness once it is turned.
const phoneFrame = (screen, x, y, width, turn) =>
    `<div class="phone" style="left:${x}px;top:${y}px;width:${width}px;transform:${turn}"><s></s>`
    + Array.from({ length: 17 }, (_, i) => `<u style="transform:translateZ(${i - 17}px)"></u>`).join('')
    + `<b></b><span><img src="${screen}"></span><em></em></div>`;

const SOLIDS = `precision highp float;uniform vec2 size;uniform vec3 paint,turn;uniform float kind;
mat2 spin(float a){float c=cos(a),s=sin(a);return mat2(c,-s,s,c);}
float map(vec3 p){p.yz*=spin(turn.x);p.xz*=spin(turn.y);p.xy*=spin(turn.z);
if(kind<.5)return length(vec2(length(p.xy)-.92,p.z))-.4;
if(kind<1.5)return length(p)-1.2;
if(kind<2.5){vec3 q=abs(p)-.62;return length(max(q,0.))+min(max(q.x,max(q.y,q.z)),0.)-.26;}
p.y-=clamp(p.y,-.72,.72);return length(p)-.52;}
vec3 sky(vec3 d){float t=d.y*.5+.5;vec3 c=mix(vec3(.10,.07,.34),vec3(.80,.88,1.),smoothstep(.25,1.,t));
c+=vec3(1.)*smoothstep(.86,.97,dot(d,normalize(vec3(-.5,.75,.55))));
return c+vec3(.65,.3,.9)*pow(max(dot(d,normalize(vec3(.9,-.1,.2))),0.),4.)*.7;}
vec4 look(vec2 at){vec2 u=(at*2.-size)/size.y*1.5;vec3 o=vec3(u*.72,5.),d=normalize(vec3(u*.09,-1.));float t=2.;
for(int i=0;i<90;i++){float h=map(o+d*t);if(h<.0008)break;t+=h;if(t>9.)return vec4(0.);}
vec3 p=o+d*t;vec2 e=vec2(.001,0.);vec3 n=normalize(vec3(map(p+e.xyy)-map(p-e.xyy),map(p+e.yxy)-map(p-e.yxy),map(p+e.yyx)-map(p-e.yyx)));
float lit=max(dot(n,normalize(vec3(-.45,.8,.6))),0.),rim=pow(1.-max(dot(n,-d),0.),3.);
float shade=clamp(map(p+n*.35)/.35,.35,1.);
vec3 c=paint*(.34+.85*lit)*shade+paint*vec3(.25,.2,.5)*max(-n.y,0.);
return vec4(c+sky(reflect(d,n))*(.1+.75*rim)*shade,1.);}
void main(){vec4 c=vec4(0.);for(int i=0;i<9;i++)c+=look(gl_FragCoord.xy+vec2(mod(float(i),3.)-1.,floor(float(i)/3.)-1.)/3.);gl_FragColor=c/9.;}`;

/** Draws one glossy solid, 0 ring, 1 ball, 2 cube, 3 capsule, on a clear ground. */
async function solid(page, kind, paint, turn) {
    return page.evaluate(([source, k, colour, angles]) => {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 420;
        const gl = canvas.getContext('webgl', { premultipliedAlpha: true, preserveDrawingBuffer: true });
        const program = gl.createProgram();
        [[gl.VERTEX_SHADER, 'attribute vec2 p;void main(){gl_Position=vec4(p,0.,1.);}'], [gl.FRAGMENT_SHADER, source]].forEach(([type, text]) => {
            const shader = gl.createShader(type);
            gl.shaderSource(shader, text);
            gl.compileShader(shader);
            if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(shader));
            gl.attachShader(program, shader);
        });
        gl.linkProgram(program);
        gl.useProgram(program);
        gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
        gl.enableVertexAttribArray(0);
        gl.vertexAttribPointer(gl.getAttribLocation(program, 'p'), 2, gl.FLOAT, false, 0, 0);
        const place = name => gl.getUniformLocation(program, name);
        gl.uniform2f(place('size'), 420, 420);
        gl.uniform1f(place('kind'), k);
        gl.uniform3fv(place('paint'), colour);
        gl.uniform3fv(place('turn'), angles);
        gl.drawArrays(gl.TRIANGLES, 0, 3);
        return canvas.toDataURL('image/png');
    }, [SOLIDS, kind, paint, turn]);
}

/** Draws the markup and saves it as WebP, its clear ground kept. */
async function compose(page, name, width, height, scale, theme, markup, quality = 0.86) {
    if (PICTURES && !PICTURES.includes(name)) return null;
    const ground = markup.includes('class="glow"') ? ' ground' : '';
    await page.setContent(`<style>${STYLE}</style><div id="stage" class="${theme}${ground}" style="width:${width}px;height:${height}px">${markup}</div>`);
    await page.evaluate(() => Promise.all([document.fonts.ready, ...[...document.images].map(i => i.decode())]));
    const png = await page.locator('#stage').screenshot({ omitBackground: true });
    const webp = await page.evaluate(async ([data, factor, q]) => {
        const image = new Image();
        image.src = data;
        await image.decode();
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(image.width * factor);
        canvas.height = Math.round(image.height * factor);
        const pen = canvas.getContext('2d');
        pen.imageSmoothingQuality = 'high';
        pen.drawImage(image, 0, 0, canvas.width, canvas.height);
        return canvas.toDataURL('image/webp', q);
    }, ['data:image/png;base64,' + png.toString('base64'), scale / 2, quality]);
    fs.writeFileSync(path.join(OUT, name + '.webp'), Buffer.from(webp.split(',')[1], 'base64'));
    return png;
}

/** The tour: each template held, then faded into the next, for ever. */
async function composeTour(page) {
    if (PICTURES && !PICTURES.includes('templates-tour')) return;
    const width = 1100, height = 718;
    TOUR.forEach((key, i) => fs.rmSync(shot('tour-' + i), { force: true }));
    for (let i = 0; i < TOUR.length; i++) {
        const png = await compose(page, 'templates-tour-still', width, height, 1, 'light',
            win('site-' + TOUR[i], 0, 0, width, 'box-shadow:none'), 0.82);
        fs.writeFileSync(shot('tour-' + i), png);
    }
    // The still a visitor who asked for less motion gets is the last one.
    const hold = 2.4, fade = 0.5, step = hold + fade, n = TOUR.length;
    const inputs = [];
    for (let i = 0; i <= n; i++) inputs.push('-framerate', '12', '-loop', '1', '-t', String(step + fade), '-i', shot('tour-' + (i % n)));
    let graph = '', last = '[0:v]';
    for (let i = 1; i <= n; i++) {
        graph += `${last}[${i}:v]xfade=transition=fade:duration=${fade}:offset=${(step * i - fade).toFixed(2)}[x${i}];`;
        last = `[x${i}]`;
    }
    graph += `${last}trim=start=0:end=${step * n},scale=${width}:-1:flags=lanczos,fps=12,format=yuva420p[v]`;
    execFileSync('ffmpeg', ['-y', '-loglevel', 'error', ...inputs, '-filter_complex', graph, '-map', '[v]',
        '-c:v', 'libwebp_anim', '-quality', '72', '-compression_level', '4', '-loop', '0', path.join(OUT, 'templates-tour.webp')]);
}

async function composeAll(browser) {
    const ctx = await browser.newContext({ viewport: { width: 1700, height: 1200 }, deviceScaleFactor: 2 });
    const page = await ctx.newPage();

    const screens = {};
    for (const name of ['cafe', 'store', 'travel', 'dashboard', 'workspace']) screens[name] = await safeScreen(page, 'phone-' + name);
    const ring = await solid(page, 0, [1, .42, .36], [.75, .55, 0]);
    const ball = await solid(page, 1, [.18, .78, .8], [0, 0, 0]);
    const cube = await solid(page, 2, [1, .74, .2], [.6, .75, 0]);
    const pill = await solid(page, 3, [.55, .36, 1], [.5, .3, .8]);
    const put = (art, x, y, width) =>
        `<img class="solid" src="${art}" style="left:${x}px;top:${y}px;width:${width}px;filter:drop-shadow(0 22px 20px rgba(6,4,30,.45))">`;
    const phone = (name, ...place) => phoneFrame(screens[name], ...place);

    await compose(page, 'hero', 1400, 860, 1.43, 'light', '<div class="glow"></div>'
        + put(ring, 1130, 20, 230) + put(pill, 1306, 196, 96) + put(ball, 20, 684, 160)
        + '<div class="scene">' + win('editor', 74, 62, 1130, 'transform:rotateY(13deg) rotateX(5deg) rotateZ(-.6deg);transform-origin:40% 50%') + '</div>'
        + '<div class="scene">' + phone('cafe', 1050, 236, 262, 'rotateY(-24deg) rotateX(6deg) rotateZ(3deg)') + '</div>'
        + put(cube, 930, 688, 140));
    await compose(page, 'templates-wall', 1400, 760, 1.43, 'light', '<div class="glow"></div><div class="scene" style="perspective:2600px"><div class="wall" style="left:-210px;top:-560px;width:1960px">'
        + [0, 1, 2, 3].map(c => '<div>' + WALL.map(row => `<img src="${img('site-' + row[c])}">`).join('') + '</div>').join('') + '</div></div>', 0.82);
    await compose(page, 'assistant', 1400, 860, 1.29, 'light', '<div class="glow"></div>' + put(ring, 1150, 14, 200) + put(ball, 930, 700, 150)
        + win('answer', 44, 88, 1050)
        + `<div class="win" style="left:1050px;top:226px;width:306px"><img src="${img('column')}"></div>`);
    await compose(page, 'phones', 1400, 700, 1.29, 'light', '<div class="glow"></div>' + put(cube, 628, 18, 130) + put(ball, 18, 540, 130) + put(pill, 1282, 24, 100)
        + '<div class="scene">' + ['store', 'dashboard', 'travel', 'workspace']
            .map((name, i) => phone(name, 92 + i * 317, i % 2 ? 82 : 46, 264, `rotateY(${i < 2 ? 24 : -24}deg) rotateX(4deg)`)).join('') + '</div>');
    const card = (i, x, y, height, turn) => `<img class="card" src="${img('card-' + CANVAS_CARDS[i])}" style="left:${x}px;top:${y}px;height:${height}px;transform:${turn}">`;
    await compose(page, 'artifact-canvas', 1400, 800, 1.43, 'light', '<div class="glow"></div>' + put(ring, 1196, 300, 170) + put(pill, 10, 660, 120)
        + win('canvas', 48, 64, 1010) + '<div class="scene">'
        + card(0, 1040, 60, 330, 'rotateY(-24deg) rotateZ(4deg)') + card(1, 1160, 40, 200, 'rotateY(-24deg) rotateZ(6deg)')
        + card(3, 1150, 470, 290, 'rotateY(-24deg) rotateZ(4deg)') + card(2, 990, 560, 200, 'rotateY(-24deg) rotateZ(-4deg)') + '</div>');
    const colours = ['#2f7bff', '#0fa67a', '#f59a1c', '#8b4dff', '#ef5c4e', '#0b9fc2', '#e0479e', '#5b63f0'];
    const duty = ([icon, title, rhythm], i) => {
        const right = i % 2, row = i >> 1, near = row === 1 || row === 2;
        const x = right ? (near ? 968 : 902) : (near ? 96 : 162);
        return `<div class="duty" style="left:${x}px;top:${42 + row * 130}px;transform:rotateY(${right ? -22 : 22}deg) rotateX(4deg)"><i class="bi bi-${icon}" style="background:${colours[i]}"></i><div><h4>${title}</h4><p>${rhythm}</p></div></div>`;
    };
    const icons = path.join(__dirname, '../../pinegrap/assets');
    const font = fs.readFileSync(path.join(icons, 'fonts/bootstrap-icons/fonts/bootstrap-icons.woff2')).toString('base64');
    const sheet = fs.readFileSync(path.join(icons, 'fonts/bootstrap-icons/bootstrap-icons.min.css'), 'utf8').replace(/@font-face\{[^}]*\}/, '');
    const mascot = fs.readFileSync(path.join(icons, 'images/pinegrap-mascot-still.webp')).toString('base64');
    const iconFont = `<style>@font-face{font-family:bootstrap-icons;src:url(data:font/woff2;base64,${font})}${sheet}</style>`;
    await compose(page, 'site-keeper', 1400, 600, 1.29, 'light', iconFont + '<div class="glow"></div>'
        + '<div class="scene"><div class="orbit"></div></div>' + put(ring, 520, 420, 130) + put(ball, 812, 96, 84) + put(cube, 790, 430, 104) + put(pill, 520, 70, 96)
        + `<div class="keeper"><img src="data:image/webp;base64,${mascot}"></div><div class="scene">` + DUTIES.map(duty).join('') + '</div>');
    const wake = ([icon, colour, when, title, note], i) =>
        `<div class="wake${i === 1 ? ' own' : ''}" style="left:${48 + i * 336}px;top:${i % 2 ? 84 : 186}px;transform:rotateY(${[18, 7, -7, -18][i]}deg) rotateX(5deg)"><i class="bi bi-${icon}" style="background:${colour}"></i><small>${when}</small><h4>${title}</h4><p>${note}</p></div>`;
    await compose(page, 'site-keeper-wakes', 1400, 500, 1.29, 'light', iconFont + '<div class="glow"></div>'
        + '<svg class="path" viewBox="0 0 1400 500" fill="none" stroke="rgba(255,255,255,.55)" stroke-width="4" stroke-linecap="round" stroke-dasharray="1 14"><path d="M-10 420C120 470 260 470 380 380S640 60 760 60 960 470 1080 440 1300 60 1410 60"/></svg>'
        + put(pill, 238, 30, 96) + put(ball, 604, 372, 88) + put(ring, 836, 22, 116) + put(cube, 1256, 372, 96)
        + '<div class="scene">' + WAKES.map(wake).join('') + '</div>');
    await compose(page, 'page-designer', 1200, 780, 1.2, 'light', win('editor', 0, 0, 1200, 'box-shadow:none'));
    for (const name of Object.keys(SCREENS)) {
        await compose(page, name, 1200, 780, 1.2, 'light', win(name, 0, 0, 1200, 'box-shadow:none'));
    }
    await composeTour(page);
    await ctx.close();
}

async function main() {
    fs.mkdirSync(SHOTS, { recursive: true });
    const browser = await chromium.launch();
    try {
        if (STEPS.includes('sites')) await Promise.all([shootSites(browser), shootEditor(browser)]);
        if (STEPS.includes('canvas')) await shootCanvas(browser);
        if (STEPS.includes('panel')) await shootPanel(browser);
        if (STEPS.includes('compose')) await composeAll(browser);
    } finally {
        await browser.close();
    }
}

main().catch(error => {
    console.error(error.message);
    process.exit(1);
});
