# Sulav Yatra — agent entry point

Read this file first, then [PROGRESS.md](PROGRESS.md). Read only the relevant linked document before opening implementation files. GitHub is the durable source of project context; do not depend on a previous chat being available.

## Mission and architecture
- Nepal travel platform: accurate, original, experience-led content, trustworthy contributors, fast mobile UX and search visibility.
- Astro static frontend at https://sulavyatra.com; WordPress at https://cms.sulavyatra.com is the headless CMS. Supabase currently stores newsletter subscriptions; Zoho is separate business mail.
- Production uses Coolify, Dockerfile, Node 22 LTS builder and Nginx on port 80. Do not switch back to Nixpacks or run Astro preview as production server.
- Keep WordPress for editorial content; future hotels/stays, occupancy and provider integrations are separate domains, not part of the current CMS or newsletter schema.

## Locate work quickly
| Task | Start here |
|---|---|
| Current status and next task | PROGRESS.md |
| System boundaries / routes | docs/ARCHITECTURE.md |
| Authors, contributors and publishing | docs/PUBLISHING.md |
| WordPress API / newsletter | docs/API-CONTRACTS.md, src/lib/ |
| Deployment and rollback | docs/DEPLOYMENT.md, Dockerfile, nginx.conf |
| SEO and shared layout | src/layouts/MainLayout.astro, src/lib/seo.ts, astro.config.mjs |
| Article / category / search | src/pages/[slug].astro, src/pages/category/[slug].astro, src/pages/search.astro |
| Profiles | src/lib/editorial.ts, src/components/editorial/AuthorProfile.astro, wordpress/mu-plugins/ |
| Visual language | src/styles/variables.css, src/components/ |
| Offline acceptance checks | tests/build-smoke.mjs |

## Operating rules
1. Check branch and git status; preserve existing user changes. Make small, reviewable changes on a branch. No merge, production deployment, DB migration, secret change or live publishing unless explicitly authorized.
2. Prefer the smallest correct solution. Preserve existing public article, category and author URLs; add redirects for deliberate URL changes. Keep SEO title, visible heading and navigation label separate. Brand colors: #0071BA and #F07D00.
3. Do not hardcode content from WordPress, contributor biographies, secrets, tokens or real subscriber data. Use real, approved bylines and consented public profile fields. Never give database or CMS privileges merely to create a public identity.
4. Treat query strings and API content as untrusted when inserting into browser DOM. Never interpolate them into innerHTML. WordPress article/category HTML is a separate trusted-editor boundary; don't grant anonymous editing privileges. Keep secrets server-side; public Supabase credentials are only acceptable with restrictive RLS.
5. Use npm and the committed lockfile. Run npm ci when necessary, npm run test:smoke for offline CMS routes and npm run build for a real configured deployment check when allowed. Do not claim tests you couldn't run. PHP changes need php -l and a staging CMS test.
6. Verify the affected route, canonical, internal links, mobile layout and error behavior as relevant. Investigate the cause of failures before upgrading infrastructure or dependencies.
7. At the end of meaningful work update PROGRESS.md with verified results, pending blockers and the next concrete step. Keep it concise; put durable decisions in docs and use Git history rather than a duplicate changelog.

## Communication
Sunil prefers a short explanation followed by exact, copy-pastable commands, one step at a time for server changes. Distinguish local, GitHub, CMS shell and Coolify. Report what changed, what was tested, what remains uncertain, and the next safe action. Do not ask him to repeat context already in the repository.
