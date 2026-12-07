'use strict';
const $ = id => document.getElementById(id);
const csrf = $('cms').dataset.csrf;
let articles = [], knownTags = [], id = null, dirty = false, insertion = null;
const colors={default:'#343346',red:'#b42332',blue:'#2456b2',green:'#23734a',orange:'#ad5600'};
const colorByValue=Object.fromEntries(Object.entries(colors).flatMap(([key,hex])=>[[hex,key],[`rgb(${parseInt(hex.slice(1,3),16)}, ${parseInt(hex.slice(3,5),16)}, ${parseInt(hex.slice(5,7),16)})`,key]]));
document.addEventListener('selectionchange',()=>{const selection=window.getSelection();if(!selection||!selection.rangeCount)return;const range=selection.getRangeAt(0);const el=range.startContainer.nodeType===Node.ELEMENT_NODE?range.startContainer:range.startContainer.parentElement;const editor=el?.closest('.rich-input');if(editor && editor.contains(range.endContainer)){const copy=range.cloneRange();copy.collapse(false);insertion={editor,range:copy};}});
async function api(action, fields = {}) {
  const data = new FormData(); data.set('action', action); data.set('csrf', csrf);
  for (const [key, value] of Object.entries(fields)) data.set(key, value);
  const response = await fetch('api.php', {method:'POST', body:data, credentials:'same-origin'});
  const json = await response.json(); if (!response.ok) throw new Error(json.error || 'エラーが発生しました。'); return json.data;
}
function message(text) { $('message').textContent = text; }
function button(text, action) { const b=document.createElement('button'); b.type='button'; b.textContent=text; b.addEventListener('mousedown',e=>e.preventDefault()); b.onclick=action; return b; }
function validLink(value) { try { const url=new URL(value); return ['http:','https:'].includes(url.protocol) ? url.href : null; } catch { return null; } }
function selectionIn(editor) { const selection=window.getSelection(); return selection && selection.rangeCount && editor.contains(selection.anchorNode) && editor.contains(selection.focusNode) && !selection.isCollapsed; }
function addRuns(editor, runs) {
  for (const run of runs) {
    let el=document.createTextNode(run.text || '');
    if (run.bold) { const b=document.createElement('strong'); b.append(el); el=b; }
    if (run.color && colors[run.color]) { const span=document.createElement('span'); span.style.color=colors[run.color]; span.append(el); el=span; }
    if (run.href && validLink(run.href)) { const a=document.createElement('a'); a.href=run.href; a.append(el); el=a; }
    editor.append(el);
  }
}
// Convert editor DOM to a small structured format. Unknown markup is flattened to text;
// the server independently validates and escapes every value before publication.
function readRuns(editor) {
  const runs=[];
  function walk(node, bold=false, href=null, color=null) {
    if (node.nodeType === Node.TEXT_NODE) { if (node.nodeValue) runs.push({text:node.nodeValue,...(bold?{bold:true}:{}),...(href?{href}:{}),...(color?{color}:{})}); return; }
    if (node.nodeType !== Node.ELEMENT_NODE) return;
    if (node.tagName === 'BR') { runs.push({text:'\n',...(bold?{bold:true}:{}),...(href?{href}:{}),...(color?{color}:{})}); return; }
    const nextBold=bold || ['B','STRONG'].includes(node.tagName);
    const nextHref=node.tagName === 'A' ? validLink(node.getAttribute('href')) : href;
    const specified=node.getAttribute('color') || node.style?.color || '';
    const mapped=colorByValue[specified.toLowerCase()];
    const nextColor=mapped==='default'?null:(mapped || color);
    const isBlock=node!==editor && ['DIV','P'].includes(node.tagName);
    if (isBlock && runs.length && !runs[runs.length-1].text.endsWith('\n')) runs.push({text:'\n'});
    for (const child of node.childNodes) walk(child,nextBold,nextHref,nextColor);
  }
  walk(editor); return runs.length ? runs : [{text:''}];
}
function block(type, value = '') {
  const wrap=document.createElement('section'); wrap.className='editor-block'; wrap.dataset.type=type;
  const label=document.createElement('div'); label.className='block-label'; label.textContent=type==='heading'?'見出し':type==='image'?'画像':type==='list'?'箇条書き':'段落'; wrap.append(label);
  let input;
  if (type==='image') {
    const l=document.createElement('label'); l.textContent='画像の説明 '; input=document.createElement('input'); input.value=value; input.dataset.src=''; l.append(input); wrap.append(l); const preview=document.createElement('img'); preview.className='image-preview'; preview.alt='追加した画像'; wrap.append(preview);
  } else if (type==='list') {
    input=document.createElement('textarea'); input.className='list-input'; input.setAttribute('aria-label','箇条書き（1行に1項目）'); input.placeholder='1行に1項目を入力'; input.value=Array.isArray(value)?value.join('\n'):value; wrap.append(input);
  } else {
    const tools=document.createElement('div'); tools.className='editor-toolbar';
    input=document.createElement('div'); input.className='rich-input'; input.contentEditable='true'; input.setAttribute('role','textbox'); input.setAttribute('aria-label',type==='heading'?'見出し':'本文'); input.setAttribute('aria-multiline','true');
    addRuns(input, Array.isArray(value)?value:[{text:value}]);
    tools.append(button('太字',()=>{ if(!selectionIn(input)){message('太字にする文字を選択してください。');return;} document.execCommand('bold'); dirty=true; input.focus(); }));
    tools.append(button('リンク',()=>{ if(!selectionIn(input)){message('リンクにする文字を選択してください。');return;} const selection=window.getSelection(), range=selection.getRangeAt(0).cloneRange(); const entered=prompt('リンク先のURLを入力してください（https:// または http://）'); if(entered===null)return; const url=validLink(entered.trim()); if(!url){message('httpまたはhttpsで始まるURLを入力してください。');return;} input.focus(); selection.removeAllRanges(); selection.addRange(range); document.execCommand('createLink',false,url); dirty=true; }));
    const palette=document.createElement('div'); palette.className='color-palette'; palette.setAttribute('aria-label','文字色');
    for(const [name,label] of [['default','標準'],['red','赤'],['blue','青'],['green','緑'],['orange','オレンジ']]) {
      const change=button('文字色: '+label,()=>{if(!selectionIn(input)){message('色を変える文字を選択してください。');return;} document.execCommand('foreColor',false,colors[name]);dirty=true;input.focus();});
      change.className='color-choice color-'+name; palette.append(change);
    }
    tools.append(palette);
    input.addEventListener('paste', e=>{e.preventDefault(); document.execCommand('insertText',false,e.clipboardData.getData('text/plain'));});
    input.addEventListener('input',()=>{dirty=true;}); wrap.append(tools,input);
  }
  input.addEventListener('input',()=>{dirty=true;});
  wrap.append(button('上へ',()=>{if(wrap.previousElementSibling){wrap.parentElement.insertBefore(wrap,wrap.previousElementSibling);dirty=true;}}),button('下へ',()=>{if(wrap.nextElementSibling){wrap.parentElement.insertBefore(wrap.nextElementSibling,wrap);dirty=true;}}),button('この項目を削除',()=>{wrap.remove();dirty=true;})); $('blocks').append(wrap); return input;
}
function edit(article) {
  insertion=null; id=article?.id||null; $('title').value=article?.title||''; $('category').value=article?.category||'news'; $('tags').value=(article?.tags||[]).join(', '); $('blocks').replaceChildren();
  for (const b of article?.blocks||[]) { const input=block(b.type,b.type==='image'?b.alt:b.type==='list'?b.items:b.runs); if(b.type==='image'){input.dataset.src=b.src; input.closest('.editor-block').querySelector('img').src='media.php?name='+encodeURIComponent(b.src);} }
  if (!$('blocks').children.length) block('paragraph'); dirty=false;
}
function showList() { $('editor-view').hidden=true; $('list-view').hidden=false; }
function openEditor(article) { edit(article); $('form-heading').textContent=article?'記事を編集':'新しい記事'; $('list-view').hidden=true; $('editor-view').hidden=false; renderTags(); $('title').focus(); }
function selectedTags() { return $('tags').value.split(/[,、]/).map(t=>t.trim().replace(/^#/, '')).filter(Boolean); }
function renderTags() {
  const selected=selectedTags(); $('tag-suggestions').replaceChildren(); $('tag-empty').hidden=knownTags.length>0;
  for (const tag of knownTags) {
    const chip=document.createElement('button'); chip.type='button'; chip.className='tag-chip'; chip.textContent='#'+tag;
    chip.setAttribute('aria-pressed',String(selected.includes(tag)));
    chip.onclick=()=>{const current=selectedTags(); const index=current.indexOf(tag); if(index>=0) current.splice(index,1); else {if(current.length>=10){message('タグは10個までです。');return;} current.push(tag);} $('tags').value=current.join(', ');dirty=true;renderTags();};
    $('tag-suggestions').append(chip);
  }
}
async function refresh() {
  [articles,knownTags]=await Promise.all([api('list'),api('tags')]); renderTags(); $('article-list').replaceChildren(); $('list-empty').hidden=articles.length>0;
  for (const article of articles) {
    const li=document.createElement('li'); const info=document.createElement('div');
    const title=document.createElement('strong'); title.textContent=article.title; info.append(title);
    const meta=document.createElement('span'); meta.textContent=(article.category==='news'?'新着情報':'ブログ')+(article.updated?'　'+article.updated:''); info.append(meta);
    const action=button('編集',()=>{if(mayDiscard())openEditor(article);}); action.setAttribute('aria-label', article.title+'を編集'); li.append(info,action); $('article-list').append(li);
  }
}
function mayDiscard() { return !dirty || confirm('保存していない変更があります。移動しますか？'); }
$('new').onclick=()=>{if(mayDiscard())openEditor();};
$('back').onclick=()=>{if(mayDiscard()){dirty=false;showList();}};
for(const name of ['title','category','tags']) $(name).addEventListener('input',()=>{dirty=true; if(name==='tags')renderTags();});
$('add-paragraph').onclick=()=>{block('paragraph');dirty=true;}; $('add-heading').onclick=()=>{block('heading');dirty=true;}; $('add-list').onclick=()=>{block('list');dirty=true;};
$('upload').onclick=async()=>{try{const file=$('image').files[0];if(!file)throw new Error('画像を選択してください。');const position=insertion && insertion.editor.isConnected ? {editor:insertion.editor,range:insertion.range.cloneRange()} : null;const result=await api('upload',{image:file});const input=block('image',$('alt').value);input.dataset.src=result.name;const imageBlock=input.closest('.editor-block');imageBlock.querySelector('img').src='media.php?name='+encodeURIComponent(result.name);if(position && position.editor.isConnected && position.editor.contains(position.range.endContainer)){const wrap=position.editor.closest('.editor-block');const tail=position.range.cloneRange();tail.collapse(false);tail.setEnd(position.editor,position.editor.childNodes.length);const fragment=tail.extractContents();wrap.after(imageBlock);if(fragment.textContent || fragment.querySelector?.('br')){const next=block('paragraph');next.replaceChildren(fragment);imageBlock.after(next.closest('.editor-block'));}} insertion=null;$('image').value='';$('alt').value='';dirty=true;message('画像を追加しました。');}catch(e){message(e.message);}};
function articleData(){const blocks=[...$('blocks').children].map(node=>{if(node.dataset.type==='image'){const input=node.querySelector('input');return {type:'image',src:input.dataset.src,alt:input.value};} if(node.dataset.type==='list')return {type:'list',items:node.querySelector('textarea').value.split(/\r?\n/).map(x=>x.trim()).filter(Boolean)}; return {type:node.dataset.type,runs:readRuns(node.querySelector('.rich-input'))};});return {id:id||crypto.randomUUID().replaceAll('-',''),title:$('title').value,category:$('category').value,tags:selectedTags(),blocks};}
$('preview').onclick=()=>{try{const form=document.createElement('form');form.method='post';form.action='preview.php';form.target='_blank';for(const [name,value] of Object.entries({csrf,article:JSON.stringify(articleData())})){const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input);}document.body.append(form);form.submit();form.remove();}catch(e){message(e.message);}};
$('save').onclick=async()=>{try{const result=await api('save',{article:JSON.stringify(articleData())});id=result.id;dirty=false;await refresh();message('下書きを保存しました。');}catch(e){message(e.message);}};
$('publish').onclick=async()=>{try{if(!id)throw new Error('公開前に記事を保存してください。');if(dirty)throw new Error('変更を保存してから公開してください。');if(!confirm('保存済みの内容を公開しますか？'))return;await api('publish',{id});message('保存済みの記事を公開しました。');}catch(e){message(e.message);}};
$('unpublish').onclick=async()=>{try{if(!id)throw new Error('記事を選択してください。');if(!confirm('この記事を非公開にしますか？'))return;await api('unpublish',{id});message('記事を非公開にしました。');}catch(e){message(e.message);}};
$('delete').onclick=async()=>{try{if(!id)throw new Error('記事を選択してください。');if(!confirm('この記事を削除しますか？ 公開中の場合は先に非公開にしてください。'))return;await api('delete',{id});edit();showList();await refresh();message('記事を削除しました。');}catch(e){message(e.message);}};
showList(); refresh().catch(e=>message(e.message));
