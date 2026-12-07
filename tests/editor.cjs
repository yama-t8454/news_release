const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const browser = await chromium.launch({executablePath:'/usr/bin/chromium',headless:true,args:['--no-sandbox']});
  try {
    const page=await browser.newPage(); page.setDefaultTimeout(5000);
    await page.setContent(`<div id="cms" data-csrf="test"><div id="message"></div><div id="list-view"><ul id="article-list"></ul><p id="list-empty" hidden></p><button id="new">新規作成</button></div><div id="editor-view" hidden><button id="back">戻る</button><h3 id="form-heading"></h3><input id="title"><select id="category"><option value="news">news</option></select><input id="tags"><div id="tag-suggestions"></div><p id="tag-empty" hidden></p><div id="blocks"></div><button id="add-paragraph"></button><button id="add-heading"></button><button id="add-list"></button><button id="preview"></button><input type="file" id="image"><input id="alt"><button id="upload"></button><button id="save"></button><button id="publish"></button><button id="unpublish"></button><button id="delete"></button></div></div>`);
    await page.evaluate(() => {Object.defineProperty(window.crypto,'randomUUID',{value:()=> 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'});window.records=[];window.fetch=async(_url,opts)=>{const a=opts.body.get('action');if(a==='tags')return {ok:true,json:async()=>({data:['お知らせ','イベント']})};if(a==='save'){const item=JSON.parse(opts.body.get('article'));window.records=[item];return {ok:true,json:async()=>({data:item})};}return {ok:true,json:async()=>({data:window.records})};};});
    await page.addScriptTag({path:path.resolve('public/admin/editor.js')});
    await page.locator('#new').click(); await page.locator('#title').fill('書式テスト'); await page.getByRole('button',{name:'#お知らせ'}).click(); if(await page.locator('#tags').inputValue()!=='お知らせ')throw Error('tag selection failed');
    const editor=page.locator('.rich-input').first(); await editor.fill('太字とリンク');
    await editor.evaluate(el=>{const s=window.getSelection(), r=document.createRange();r.setStart(el.firstChild,0);r.setEnd(el.firstChild,2);s.removeAllRanges();s.addRange(r);});
    await page.getByRole('button',{name:'太字',exact:true}).click();
    if(await editor.locator('strong,b').count()!==1)throw Error('bold missing');
    await page.locator('#add-list').click(); await page.getByRole('textbox',{name:'箇条書き（1行に1項目）'}).fill('りんご\nみかん'); await page.locator('#save').click(); await page.waitForFunction(()=>window.records.length===1);
    const saved=await page.evaluate(()=>window.records[0]);
    if(saved.tags[0]!=='お知らせ')throw Error('tag not saved'); if(!saved.blocks[0].runs.some(r=>r.bold && r.text==='太字'))throw Error('bold not saved'); if(saved.blocks[1].items.join(',')!=='りんご,みかん')throw Error('list not saved');
    await page.locator('#back').click(); await page.getByRole('button',{name:'書式テストを編集'}).click();
    if(await page.locator('.rich-input strong').count()!==1)throw Error('bold not restored'); if(await page.getByRole('button',{name:'#お知らせ'}).getAttribute('aria-pressed')!=='true')throw Error('selected tag not restored'); await page.getByRole('button',{name:'#お知らせ'}).click(); if(await page.locator('#tags').inputValue()!=='')throw Error('tag toggle failed'); if(await page.getByRole('textbox',{name:'箇条書き（1行に1項目）'}).inputValue()!=='りんご\nみかん')throw Error('list not restored');
    const current=page.locator('.rich-input').first();
    await current.evaluate(el=>{const text=Array.from(el.childNodes).find(n=>n.nodeType===Node.TEXT_NODE); const s=window.getSelection(),r=document.createRange();r.setStart(text,1);r.setEnd(text,text.length);s.removeAllRanges();s.addRange(r);});
    page.once('dialog',d=>d.accept('https://example.com/path')); await page.getByRole('button',{name:'リンク',exact:true}).click();
    await page.locator('#save').click(); await page.waitForFunction(()=>window.records[0].blocks[0].runs.some(r=>r.href==='https://example.com/path'));
    const records=await page.evaluate(()=>window.records);if(!records[0].blocks[0].runs.some(r=>r.bold))throw Error('bold lost after link');
    await current.fill('未保存'); await page.locator('#publish').click(); if(!await page.locator('#message').textContent().then(x=>x.includes('保存')))throw Error('unsaved publish not blocked');
    console.log('browser editor formatting, round-trip, link and unsaved checks passed');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
