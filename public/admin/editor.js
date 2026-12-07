'use strict';
const $ = id => document.getElementById(id);
const csrf = $('cms').dataset.csrf;
let articles = [], id = null;
async function api(action, fields = {}) {
  const data = new FormData(); data.set('action', action); data.set('csrf', csrf);
  for (const [key, value] of Object.entries(fields)) data.set(key, value);
  const response = await fetch('api.php', {method:'POST', body:data, credentials:'same-origin'});
  const json = await response.json(); if (!response.ok) throw new Error(json.error || 'エラーが発生しました。'); return json.data;
}
function message(text) { $('message').textContent = text; }
function block(type, value = '') {
  const wrap = document.createElement('div'); wrap.dataset.type = type;
  const label = document.createElement('label'); label.textContent = type === 'heading' ? '見出し ' : type === 'image' ? '画像の説明 ' : '段落 ';
  const input = document.createElement(type === 'paragraph' ? 'textarea' : 'input'); input.value = value;
  if (type === 'image') input.dataset.src = '';
  label.append(input); wrap.append(label);
  const remove = document.createElement('button'); remove.type='button'; remove.textContent='削除'; remove.onclick=()=>wrap.remove(); wrap.append(remove); $('blocks').append(wrap); return input;
}
function edit(article) {
  id = article?.id || null; $('title').value = article?.title || ''; $('category').value = article?.category || 'news'; $('tags').value = (article?.tags || []).join(', '); $('blocks').replaceChildren();
  for (const b of article?.blocks || []) { const input = block(b.type, b.type === 'image' ? b.alt : b.runs.map(r => r.text).join('')); if (b.type === 'image') input.dataset.src = b.src; else { input.dataset.originalRuns = JSON.stringify(b.runs); input.dataset.originalText = input.value; } }
  if (!$('blocks').children.length) block('paragraph');
}
async function refresh() {
  articles = await api('list'); $('article-list').replaceChildren(new Option('新しい記事', ''));
  for (const article of articles) $('article-list').add(new Option(article.title, article.id));
  $('article-list').value = id || '';
}
$('article-list').onchange = () => edit(articles.find(a => a.id === $('article-list').value));
$('new').onclick = () => { edit(); $('article-list').value=''; };
$('add-paragraph').onclick=()=>block('paragraph'); $('add-heading').onclick=()=>block('heading');
$('upload').onclick=async()=>{ try { const file=$('image').files[0]; if(!file) throw new Error('画像を選択してください。'); const result=await api('upload',{image:file}); const input=block('image',$('alt').value); input.dataset.src=result.name; $('image').value=''; $('alt').value=''; message('画像を追加しました。'); } catch(e){message(e.message);} };
$('save').onclick=async()=>{ try { const formattedChanged=[...$('blocks').children].some(node=>{const input=node.querySelector('input,textarea');if(!input.dataset.originalRuns || input.value===input.dataset.originalText)return false;return JSON.parse(input.dataset.originalRuns).some(run=>run.bold||run.href);});if(formattedChanged&&!confirm('変更した段落の太字やリンクは解除されます。続けますか？'))return;const blocks=[...$('blocks').children].map(node=>{const input=node.querySelector('input,textarea');return node.dataset.type==='image'?{type:'image',src:input.dataset.src,alt:input.value}:{type:node.dataset.type,runs:input.dataset.originalRuns && input.value === input.dataset.originalText ? JSON.parse(input.dataset.originalRuns) : [{text:input.value}]};}); const result=await api('save',{article:JSON.stringify({id:id||crypto.randomUUID().replaceAll('-',''),title:$('title').value,category:$('category').value,tags:$('tags').value.split(/[,、]/).map(t=>t.trim().replace(/^#/, '')).filter(Boolean),blocks})}); id=result.id; await refresh(); message('下書きを保存しました。'); } catch(e){message(e.message);} };
edit(); refresh().catch(e=>message(e.message));

$('publish').onclick=async()=>{try{if(!id)throw new Error('公開前に記事を保存してください。');if(!confirm('保存済みの内容を公開しますか？'))return;await api('publish',{id});message('保存済みの記事を公開しました。');}catch(e){message(e.message);}};

$('unpublish').onclick=async()=>{try{if(!id)throw new Error('記事を選択してください。');if(!confirm('この記事を非公開にしますか？'))return;await api('unpublish',{id});message('記事を非公開にしました。');}catch(e){message(e.message);}};
$('delete').onclick=async()=>{try{if(!id)throw new Error('記事を選択してください。');if(!confirm('この記事を削除しますか？ 公開中の場合は先に非公開にしてください。'))return;await api('delete',{id});edit();await refresh();message('記事を削除しました。');}catch(e){message(e.message);}};
