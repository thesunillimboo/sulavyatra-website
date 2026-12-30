# Project progress

Last updated: 2026-12-30. This file describes the proposed foundation branch, not a claim that it is deployed.

## Existing production baseline (reported by Sunil)
- Astro frontend deployed through Coolify using Dockerfile and Nginx; headless WordPress supplies articles/categories/Rank Math SEO and ACF headings.
- DNS Search Console verification, public robots.txt and sitemap; WordPress pages configured noindex. Supabase newsletter insert worked after build-time environment configuration.
- Legacy author profiles at /author/:slug. Existing CMS plugins are not versioned in this repository; the current live PHP and database configuration still need a separate export/review.

## Foundation update
- Agent instructions, project status, architecture, publishing, API and deployment docs.
- Separate editorial identities and /contributors/:slug profile pages; legacy authors and attribution stay compatible when the new CMS plugin is absent.
- Search DOM injection fixes, corrected old category/partner links, canonical/title cleanup, search/uncategorized sitemap filtering, real Nginx 404/redirect rules.
- Deterministic npm install, build-time public environment variables, Docker ignore and offline smoke suite/CI.
- Newsletter behavior unchanged; do not modify the database in this release.

## Next actions (in order)
1. Review the foundation pull request; verify CI and preview. Confirm Docker and Nginx behavior, CMS PHP syntax and WordPress admin screen on staging or a backed-up test instance.
2. Install the new editorial MU plugin on CMS only after review. Verify /editorial-profiles and a published test post's editorial_profile, legacy public API privacy, and no account creation. Remove test content.
3. Create the approved contributor profile in WordPress; confirm real name, photo rights, public biographical details and attribution. Select the profile on the approved draft. Publish only after editorial review and rebuild.
4. Check live newsletter, links, sitemap, canonical, contributor schema, HTTP 404 and redirects after deployment.
5. Resolve remaining audit backlog: verify missing legal pages and policy copy; test newsletter RLS/abuse controls, consent and unsubscribe before campaigns; export existing live MU plugins separately; add category/archive pagination beyond current display limits; review dependencies and performance with measured data. Consider automated rebuilds on publish only with authentication and coalescing.
6. Long-term: design hotel/stay inventory and activity-provider integrations as separate authenticated services, when the MVP and commercial requirements are clear.

## Validation
Local verification on 2026-12-30: npm run test:smoke passed both synthetic builds (16 and 15 static pages), including correct byline, profile separation, legacy compatibility, canonical, sitemap and no rendered private email. The full inventory was fetched once per build. Git diff --check passed. Source snapshot used for local testing omitted binary assets; production assets remain untouched. PHP and Docker were not available locally; CI is configured to validate PHP syntax and Nginx routing. Live CMS, production Docker deployment, subscriber writes and actual article publication require separate verification and authorization.
