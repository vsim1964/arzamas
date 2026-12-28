'use strict';
const assert=require('node:assert/strict'),marked=require('../assets/vendor/marked.js');
const source='# Заголовок\n\n**Жирный** *Курсив* ~~Зачёркнутый~~\n\n---\n\n> Цитата\n\n3. Пункт\n   - Вложенный\n\n| A | B |\n| --- | --- |\n| 1 | 2 |\n\n[Ссылка](https://example.org)\n\n```js\nconst n=1;\n```';
const html=marked.parse(source,{gfm:true,async:false});
for(const expected of ['<h1>Заголовок</h1>','<strong>Жирный</strong>','<em>Курсив</em>','<del>Зачёркнутый</del>','<hr>','<blockquote>','<ol start="3">','<ul>','<table>','<td>2</td>','href="https://example.org"','<pre><code'])assert(html.includes(expected),expected);
console.log('PASS: Markdown structure and formatting');
