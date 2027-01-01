import assert from 'node:assert/strict';
import { searchArticles } from '../src/lib/search.mjs';
import { createServer } from 'node:http';
import { spawn } from 'node:child_process';
import { readFile, access } from 'node:fs/promises';

const cats = [
  { id: 4, slug: 'places-to-visit-in-nepal', name: 'Places To Go' },
  { id: 5, slug: 'things-to-do-in-nepal', name: 'Things To Do' },
  { id: 6, slug: 'nepal-travel-essentials', name: 'Travel Essentials' },
  { id: 9, slug: 'travelogue', name: 'Travelogue' },
  { id: 1, slug: 'uncategorized', name: 'Uncategorized' },
];
const author = { id: 7, slug: 'fixture-editor', name: 'Fixture Editor', description: 'Example editor.', acf: { user_email: 'private@example.invalid' } };
const guest = { id: 8, slug: 'fixture-contributor', name: 'Fixture Contributor', description: 'Example contributor.', acf: { author_role: 'Guest Writer', rich_author_bio: '<p>Example biography.</p>' } };
function post(id, slug, profile, categories = [4], date = '2026-01-01T00:00:00Z') {
  return { id, slug, author: 7, date, modified: date,
    title: { rendered: slug }, excerpt: { rendered: '<p>Example excerpt.</p>' }, content: { rendered: '<h2>Example section</h2><p>Example content.</p>' },
    categories, featured_media: 0, editorial_profile: profile, _embedded: { author: [author], 'wp:term': [categories.map(id => cats.find(cat => cat.id === id))] } };
}
const newContributor = { id: 10, slug: 'fixture-new-contributor', name: 'Fixture New Contributor', description: 'Profile without articles.', acf: { author_role: 'Contributor' } };
let enabled = true;
let inventoryRequests = 0;
const server = createServer((req, res) => {
  const url = new URL(req.url, 'http://localhost');
  let body;
  const route = url.pathname;
  if (route.endsWith('/editorial-profiles')) {
    if (!enabled) { res.writeHead(404); return res.end('{}'); }
    body = [guest, newContributor];
  } else if (route.endsWith('/authors')) body = [author];
  else if (route.includes('/seo/category/')) {
    const cat = cats.find(x => x.slug === route.split('/').pop());
    body = cat ? { ...cat, found: true, category_heading: cat.name, description: '<p>Fixture category.</p>', seo: {} } : { found: false };
  } else if (route.includes('/seo/')) body = { found: true, seo: { seo_title: 'Fixture title | Sulav Yatra' } };
  else if (route.endsWith('/categories')) body = cats;
  else if (route.endsWith('/posts')) {
    let posts = [post(2, 'fixture-staff-article', null), post(1, 'fixture-guest-article', enabled ? guest : null, [4, 9], '2026-12-30T00:00:00Z')];
    posts.sort((a, b) => b.date.localeCompare(a.date));
    if (url.searchParams.has('categories')) posts = posts.filter(p => p.categories.includes(Number(url.searchParams.get('categories'))));
    if (url.searchParams.has('slug')) posts = posts.filter(p => p.slug === url.searchParams.get('slug'));
    const perPage = Number(url.searchParams.get('per_page') || 10);
    const page = Number(url.searchParams.get('page') || 1);
    if (perPage === 100 && !url.searchParams.has('categories')) inventoryRequests++;
    res.setHeader('X-WP-TotalPages', Math.ceil(posts.length / perPage));
    body = posts.slice((page - 1) * perPage, page * perPage);
  } else { res.writeHead(404); return res.end('{}'); }
  res.setHeader('Content-Type', 'application/json');
  res.end(JSON.stringify(body));
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const env = { ...process.env, PUBLIC_WORDPRESS_URL: `http://127.0.0.1:${server.address().port}`, PUBLIC_SUPABASE_URL: 'https://example.supabase.co', PUBLIC_SUPABASE_PUBLISHABLE_KEY: 'sb_publishable_fixture_only' };
async function build() {
  await new Promise((resolve, reject) => {
    const child = spawn(process.execPath, ['node_modules/astro/bin/astro.mjs', 'build'], { env, stdio: 'inherit' });
    child.on('error', reject);
    child.on('exit', code => code === 0 ? resolve() : reject(new Error(`Build exited ${code}`)));
  });
}
const html = path => readFile(`dist/${path}/index.html`, 'utf8');
try {
  await build();
  const article = await html('fixture-guest-article');
  assert.match(article, /Fixture Contributor/);
  assert.match(article, /href="\/contributors\/fixture-contributor\//);
  assert.match(article, /"author":\{"@type":"Person","name":"Fixture Contributor"/);
  assert.doesNotMatch(article, /Sulav Yatra \| Sulav Yatra/);
  const contributor = await html('contributors/fixture-contributor');
  assert.match(contributor, /fixture-guest-article/);
  assert.doesNotMatch(contributor, /fixture-staff-article/);
  const newProfile = await html('contributors/fixture-new-contributor');
  assert.match(newProfile, /Fixture New Contributor/);
  assert.match(newProfile, /No published articles found for this author yet/);
  assert.match(newProfile, /canonical" href="https:\/\/sulavyatra\.com\/contributors\/fixture-new-contributor\//);
  assert.doesNotMatch(newProfile, /fixture-guest-article|fixture-staff-article/);
  const staff = await html('author/fixture-editor');
  assert.match(staff, /fixture-staff-article/);
  assert.doesNotMatch(staff, /fixture-guest-article|private@example\.invalid/);
  const search = await html('search');
  assert.match(search, /noindex, follow/);
  assert.doesNotMatch(search, /\.innerHTML\s*=/);
  assert.match(search, /action="\/search\/"/);
  assert.doesNotMatch(search, /href="\/search\?/);
  const index = JSON.parse(await readFile('dist/search-index.json', 'utf8'));
  assert.deepEqual(index.map(post => post.slug), ['fixture-guest-article', 'fixture-staff-article']);
  assert.deepEqual(searchArticles(index, 'Travelogue').map(post => post.slug), ['fixture-guest-article']);
  assert.equal(searchArticles(index, 'example content').length, 2);
  assert.equal(searchArticles(index, 'unpublished nonexistent').length, 0);
  assert.equal(searchArticles(index, ' ').length, 0);
  for (const entry of index) await access(`dist/${entry.slug}/index.html`);
  assert.doesNotMatch(JSON.stringify(index), /private@example\.invalid|editorial_profile|_embedded/);
  assert.doesNotMatch(search, /wp-json\/wp\/v2\/posts\?search/);
  const notFound = await readFile('dist/404.html', 'utf8');
  assert.match(notFound, /noindex, follow/);
  assert.match(notFound, /action="\/search\/"/);
  const sitemap = await readFile('dist/sitemap-0.xml', 'utf8');
  assert.doesNotMatch(sitemap, /search-index\.json/);
  assert.match(sitemap, /contributors\/fixture-contributor\//);
  assert.match(sitemap, /contributors\/fixture-new-contributor\//);
  assert.doesNotMatch(sitemap, /\/search\/|\/category\/uncategorized\//);
  assert.match(await html('category/places-to-visit-in-nepal'), /canonical" href="https:\/\/sulavyatra\.com\/category\/places-to-visit-in-nepal\//);
  const home = await readFile('dist/index.html', 'utf8');
  assert.match(home, /action="\/search\/"/);
  for (const page of [home, search, notFound]) {
    assert.doesNotMatch(page, /(?:href|action)="\/search(?:"|\?)/);
  }
  const latest = home.match(/<section[^>]*id="latest-articles"[^>]*>.*?<\/section>/s)?.[0] || '';
  const travelogue = home.match(/<section[^>]*id="travelogue"[^>]*>.*?<\/section>/s)?.[0] || '';
  assert.match(latest, /href="\/fixture-guest-article/);
  assert.ok(latest.indexOf('/fixture-guest-article') < latest.indexOf('/fixture-staff-article'));
  assert.match(travelogue, /href="\/fixture-guest-article/);
  assert.doesNotMatch(travelogue, /fixture-staff-article/);
  assert.match(travelogue, /href="\/category\/travelogue\/"/);
  for (const name of ['Primary navigation', 'Mobile navigation', 'Footer navigation']) {
    const nav = home.match(new RegExp(`<nav[^>]*aria-label="${name}"[^>]*>.*?</nav>`, 's'))?.[0] || '';
    assert.match(nav, /href="\/category\/travelogue\/"/);
  }
  const allArticles = await html('articles');
  assert.match(allArticles, /href="\/fixture-guest-article/);
  assert.ok(allArticles.indexOf('/fixture-guest-article') < allArticles.indexOf('/fixture-staff-article'));
  const archive = await html('category/travelogue');
  assert.match(archive, /1 story/);
  assert.match(archive, /href="\/fixture-guest-article/);
  assert.doesNotMatch(archive, /fixture-staff-article/);
  assert.match(sitemap, /\/category\/travelogue\//);
  console.log('Travelogue discovery and latest-post order: passed.');
  console.log('Editorial profiles enabled: passed.');
  enabled = false;
  await build();
  const legacy = await html('fixture-guest-article');
  assert.match(legacy, /Fixture Editor/);
  assert.doesNotMatch(legacy, /Fixture Contributor/);
  await assert.rejects(access('dist/contributors/fixture-contributor/index.html'));
  await assert.rejects(access('dist/contributors/fixture-new-contributor/index.html'));
  assert.match(await html('author/fixture-editor'), /fixture-guest-article/);
  console.log('Legacy CMS compatibility: passed.');
  assert.equal(inventoryRequests, 2, 'One complete post inventory request per build');
  console.log(`Post inventory requests across both builds: ${inventoryRequests}`);
} finally {
  server.close();
}
