// One-time import of public example content. No reference scripts are executed.
import { load } from 'cheerio';
import { readFile, writeFile, mkdir } from 'node:fs/promises';
const read = name => readFile(new URL(`../reference/${name}.html`, import.meta.url), 'utf8');
const home = load(await read('home'));
const explore = load(await read('explore'));
const authors = explore('main section').last().find('a[href^="/creator/"]').map((_, el) => {
  const a = explore(el), handle = a.attr('href').split('/').pop();
  const raw = home.html();
  const before = raw.slice(Math.max(0, raw.indexOf(`handle:"${handle}"`) - 650), raw.indexOf(`handle:"${handle}"`));
  const image = key => [...before.matchAll(new RegExp(`${key}:"([^"]+)"`, 'g'))].at(-1)?.[1] || '';
  return { handle, name: a.find('p').eq(0).text().trim(), bio: a.children('p').first().text(), stats: a.children('p').last().text(), verified: !!a.find('.lucide-badge-check').length, avatar: image('avatarUrl'), cover: image('coverUrl'), location: ({'amani.lens':'Nairobi, Kenya','nia.verses':'Dar es Salaam, Tanzania','safari.notes':'Narok, Kenya','kofi.beats':'Nairobi, Kenya','juma.codes':'Mombasa, Kenya','zawadi.eats':'Kisumu, Kenya'})[handle], followers: ({'amani.lens':48200,'nia.verses':27300,'safari.notes':18400,'kofi.beats':12100,'juma.codes':6400,'zawadi.eats':9800})[handle] };
}).get();
const parsePosts = $ => $('main article').map((_, el) => {
  const card = $(el), post = card.children('a[href^="/post/"]').first();
  const media = card.children('img, video, div').filter((_, n) => $(n).is('img,video') || $(n).find('audio').length).last();
  const source = card.children('a[href^="/post/"]').eq(1);
  const count = kind => Number((card.find(`[aria-label$=" ${kind}"]`).attr('aria-label') || '0').split(' ')[0]);
  return { id: post.attr('href')?.split('/').pop(), handle: card.find('a[href^="/creator/"]').first().attr('href')?.split('/').pop(), date: card.find('time').first().attr('datetime'), category: card.find('[data-slot="badge"]').first().text(), body: post.text().trim(), kind: card.children('video').length ? 'video' : card.find('audio').length ? 'audio' : card.children('img').length ? 'image' : 'text', media: media.is('img,video') ? media.attr('src') : media.find('audio').attr('src'), poster: media.attr('poster') || media.find('img').attr('src'), title: media.find('p').text(), tags: card.children('ul').find('a').map((_,n)=>$(n).text().replace(/^#/, '')).get(), likes: count('likes'), comments: count('comments'), reposts: count('reposts'), source: source.length ? { id: source.attr('href').split('/').pop(), handle: source.find('p').first().text().split(' · ')[0].replace('@',''), body: source.children('p').text(), media: source.find('img').attr('src') } : null };
}).get();
const posts = parsePosts(home);
for (const handle of ['amani.lens','safari.notes']) {
  for (const p of parsePosts(load(await read(`creator-${handle}`)))) if (!posts.some(x=>x.id===p.id)) posts.push(p);
}
const categories = explore('main section').first().find('a').map((_,el)=>({name:explore(el).find('p').first().text(),image:explore(el).find('img').attr('src')})).get();
const trending = explore('main ol li').map((_,el)=>({tag:explore(el).find('button>span').eq(1).text(),count:explore(el).find('button>span').eq(2).text().replace(' interactions','')})).get();
await mkdir(new URL('../src/',import.meta.url),{recursive:true});
await writeFile(new URL('../src/data.json',import.meta.url),JSON.stringify({authors,posts,categories,trending},null,2));
console.log(JSON.stringify({authors:authors.length,posts:posts.length,categories:categories.length,trending:trending.length}));
