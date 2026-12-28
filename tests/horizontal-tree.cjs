const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const path = require('node:path');
const { test } = require('node:test');
const base = path.resolve(__dirname, '..');
const p = (title, parents=[], children=[]) => ({title, picker_label:title+' (1900)', parents, children, partners:[], relationships:[], years:'1900–1980', sex:'', story:'A family story. '.repeat(30), url:'/profile', tree_url:'/interactive-tree/'});
const people = {you:p('You',['dad','mom']),dad:p('Dad',['grandpa'],['you','sister']),mom:p('Mom',[],['you','sister']),grandpa:p('Grandpa',[],['dad']),sister:p('Sister',['dad','mom'])};
const template=`<div class="familypedia-explorer" data-tree-explorer data-root="you" data-mode="children" data-example="false" data-tree-view-default="horizontal">
<script type="application/json" data-tree-data>${JSON.stringify(people)}</script><script type="application/json" data-related-labels>{}</script>
<div class="familypedia-explorer__tools"><select data-tree-view><option value="cards">Cards</option><option value="horizontal">Horizontal</option><option value="fan">Fan</option></select><select data-tree-search></select><button data-tree-related>Related</button><button data-tree-reset>Reset</button><div class="familypedia-explorer__zoom"><span>Zoom:</span><button class="familypedia-button" data-tree-zoom="-1">−</button><button class="familypedia-button" data-tree-zoom="1">+</button></div></div>
<div class="familypedia-explorer__body"><div class="familypedia-explorer__display-controls"><button data-tree-toggle-tools data-show="Show" data-hide="Hide"></button><button data-tree-fullscreen data-enter="Fullscreen" data-exit="Exit"><svg><path data-tree-fullscreen-icon /></svg></button></div><div class="familypedia-explorer__viewport"><div class="familypedia-explorer__canvas"></div></div><aside class="familypedia-explorer__details" hidden></aside></div>
<template data-tree-labels data-connection="Connected through" data-close="Close" data-open="Read profile" data-center="Center tree here" data-story="Story" data-family="Family" data-parents="Parents" data-children="Children" data-partners="Partners"></template><div data-tree-fallback></div></div>`;
const scripts=['lib/agentree/agentree.js','related-model.js','related-view.js','lib/agentree/fan.js','lib/donncha/horizontal.js','interactive-tree.js'];
const html='<!doctype html><html><head><link rel="stylesheet" href="/assets/tree.css"></head><body style="margin:0">'+template+scripts.map(p=>'<script src="/assets/'+p+'"></script>').join('')+'</body></html>';
const server=http.createServer((req,res)=>{res.setHeader('content-type','text/html; charset=utf-8');if(req.url.startsWith('/assets/')){res.setHeader('content-type',req.url.endsWith('css')?'text/css':'application/javascript');res.end(fs.readFileSync(base+req.url));}else if(req.url.startsWith('/profile'))res.end('<a href="javascript:history.back()">Back</a>');else res.end(html);});
test('horizontal ancestor map preserves off-map selection and browser-back position', async () => {
await new Promise(r=>server.listen(0,'127.0.0.1',r));const browser=await chromium.launch();try{
 const page=await browser.newPage({viewport:{width:390,height:844}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const url='http://127.0.0.1:'+server.address().port;
 await page.goto(url+'/interactive-tree/');
 await page.locator('.familypedia-horizontal__node').first().waitFor();
 assert.equal(await page.locator('[data-tree-view]').inputValue(),'horizontal');
 const positions = () => page.locator('.familypedia-horizontal__node').evaluateAll(nodes => nodes.map(node => [node.dataset.person, node.style.left, node.style.top]));
 const beforeSearch = await positions();
 await page.locator('[data-tree-toggle-tools]').click();await page.selectOption('[data-tree-search]','sister');
 await page.locator('.familypedia-explorer__details h2').waitFor();
 assert.equal(await page.locator('.familypedia-explorer__details h2').textContent(),'Sister');
 assert.deepEqual(await positions(), beforeSearch, 'Selecting an off-map relative keeps the map fixed');
 assert.equal(await page.locator('[data-person="dad"]').getAttribute('aria-pressed'), 'true');
 await page.locator('[data-tree-toggle-tools]').click();
 await page.waitForTimeout(100);
 const old=await page.locator('.familypedia-explorer__viewport').evaluate(v=>{v.scrollLeft+=35;v.scrollTop+=15;return {left:v.scrollLeft,top:v.scrollTop};});
 await page.waitForTimeout(300);
 await page.getByText('Read profile',{exact:true}).click();await page.goBack();
 await page.locator('.familypedia-horizontal__node').first().waitFor();await page.waitForTimeout(150);
 const restored=await page.locator('.familypedia-explorer__viewport').evaluate(v=>({left:v.scrollLeft,top:v.scrollTop}));
 assert.deepEqual(restored,old,'Return preserves pan');assert.equal(await page.locator('.familypedia-explorer__details h2').textContent(),'Sister');
 await page.locator('[data-tree-close]').click();
 await page.locator('[data-tree-zoom="-1"]').click();await page.locator('[data-tree-zoom="-1"]').click();
 assert.equal(await page.locator('.familypedia-horizontal__surname').first().isVisible(),true);
 await page.setViewportSize({width:1280,height:900});await page.waitForTimeout(100);
 await page.goto(url+'/interactive-tree/?view=cards');
 assert.equal(await page.locator('[data-tree-view]').inputValue(), 'cards', 'Explicit view overrides the default');
 await page.selectOption('[data-tree-view]', 'horizontal');
 assert.equal(new URL(page.url()).searchParams.get('view'), 'horizontal');
 assert.deepEqual(errors,[]);
}finally{await browser.close();await new Promise(resolve => server.close(resolve));}
});
