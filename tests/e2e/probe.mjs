import { chromium } from 'playwright-core';
import { readFileSync } from 'node:fs';
const creds = Object.fromEntries(readFileSync('/home/msgsaas/.secrets-dev','utf8').split('\n').filter(l=>l.includes('@')&&!l.startsWith('#')).map(l=>l.split('=')));
const [email, ...paths] = process.argv.slice(2);
const b = await chromium.launch({ args:['--no-sandbox'] });
const p = await (await b.newContext()).newPage();
p.on('console', m => m.type()==='error' && console.log('CONSOLE', m.text()));
p.on('pageerror', e => console.log('PAGEERROR', e.message, e.stack?.split('\n').slice(0,4).join(' | ')));
await p.goto('http://127.0.0.1:8098/login');
await p.fill('input[name=email]', email); await p.fill('input[name=password]', creds[email]);
await Promise.all([p.waitForURL(u => !u.pathname.startsWith('/login')), p.click('button[type=submit]')]);
for (const path of paths) { console.log('==', path); await p.goto('http://127.0.0.1:8098'+path); await p.waitForTimeout(1500); console.log('text len', (await p.locator('main').innerText().catch(()=>'' )).length); }
await b.close();
