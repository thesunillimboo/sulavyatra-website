import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { spawn } from 'node:child_process';
import { readFile, access } from 'node:fs/promises';

const cats = [
  { id: 4, slug: 'places-to-visit-in-nepal', name: 'Places To Go' },
  { id: 5, slug: 'things-to-do-in-nepal', name: 'Things To Do' },
  { id: 6, slug: 'nepal-travel-essentials', name: 'Travel Essentials' },
  { id: 1, slug: 'uncategorized', name: 'Uncategorized' },
];
const author = { id: 7, slug: 'fixture-editor', name: 'Fixture Editor', description: 'Example editor.', acf: { user_email: 'private@example.invalid' } };
const guest = { id: 8, slug: 'fixture-contributor', name: 'Fixture Contributor', description: 'Example contributor.', acf: { author_role: 'Guest Writer', rich_author_bio: '<p>Example biography.</p>' } };
function post(id, slug, profile) {
  return { id, slug, author: 7, date: '2026-01-01T00:00:00Z', modified: '2026-01-02T00:00:00Z',
    title: { rendered: slug }, excerpt: { rendered: '<p>Example excerpt.</p>' }, content: { rendered: '<h2>Example section</h2><p>Example content.</p>' },
    categories: [4], featured_media: 0, editorial_profile: profile, _embedded: { author: [author], 'wp:term': [[cats[0]]] } };
}
let enabled = true;
let inventoryRequests = 0;
const server = createServer((req, res) => {
  const url = new URL(req.url, 'http://localhost');
  let body;
  const route = url.pathname;
  if (route.endsWith('/editorial-profiles')) {
    if (!enabled) { res.writeHead(404); return res.end('{}'); }
    body = [guest];
  } else if (route.endsWith('/authors')) body = [author];
  else if (route.includes('/seo/category/')) {
    const cat = cats.find(x => x.slug === route.split('/').pop());
    body = cat ? { ...cat, found: true, category_heading: cat.name, description: '<p>Fixture category.</p>', seo: {} } : { found: false };
  } else if (route.includes('/seo/')) body = { found: true, seo: { seo_title: 'Fixture title | Sulav Yatra' } };
  else if (route.endsWith('/categories')) body = cats;
  else if (route.endsWith('/posts')) {
    let posts = [post(1, 'fixture-guest-article', enabled ? guest : null), post(2, 'fixture-staff-article', null)];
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
  const staff = await html('author/fixture-editor');
  assert.match(staff, /fixture-staff-article/);
  assert.doesNotMatch(staff, /fixture-guest-article|private@example\.invalid/);
  const search = await html('search');
  assert.match(search, /noindex, follow/);
  assert.doesNotMatch(search, /\.innerHTML\s*=/);
  assert.match(await readFile('dist/404.html', 'utf8'), /noindex, follow/);
  const sitemap = await readFile('dist/sitemap-0.xml', 'utf8');
  assert.match(sitemap, /contributors\/fixture-contributor\//);
  assert.doesNotMatch(sitemap, /\/search\/|\/category\/uncategorized\//);
  assert.match(await html('category/places-to-visit-in-nepal'), /canonical" href="https:\/\/sulavyatra\.com\/category\/places-to-visit-in-nepal\//);
  console.log('Editorial profiles enabled: passed.');
  enabled = false;
  await build();
  const legacy = await html('fixture-guest-article');
  assert.match(legacy, /Fixture Editor/);
  assert.doesNotMatch(legacy, /Fixture Contributor/);
  await assert.rejects(access('dist/contributors/fixture-contributor/index.html'));
  assert.match(await html('author/fixture-editor'), /fixture-guest-article/);
  console.log('Legacy CMS compatibility: passed.');
  console.log(`Post inventory requests across both builds: ${inventoryRequests}`);
} finally {
  server.close();
}
