# Project progress

Last updated: 2027-01-01.

## Production baseline
- Astro static frontend deployed through Coolify using Dockerfile and Nginx; headless WordPress supplies articles/categories/Rank Math SEO and ACF headings. DNS Search Console verification, public robots.txt and sitemap; CMS pages configured noindex. Supabase newsletter insert previously verified; Zoho is separate.
- Foundation PR #1 merged. Local smoke tests passed on Sunil's Mac. Editorial MU plugin installed on the live CMS; PHP lint and API health checks passed. Sunil confirmed a published article uses its independent contributor profile in place of the operational WordPress author. Existing author routes remain compatible. No CMS access is required for the contributor.
- Live frontend check: the Langtang Valley travelogue is first in both the homepage What's New and /articles/; the Gupha Pokhari travelogue appears in both lists too. No category-based exclusion was observed.

## Travelogue discovery (PR #2 merged)
- Add Travelogue to desktop/mobile menus, hero quick links, Explore Nepal, footer, and a dedicated homepage section that draws the newest three matching posts from WordPress. Reuse /category/travelogue/ (no URL change); use story/stories on this archive.
- Latest lists and article routes share a single complete date-descending inventory during static builds; no placeholder article cards on API failure. Publication date still determines ranking. Category membership, not primary category, controls the Travelogue section.
- Offline smoke suite passed on 2026-12-30 (17 and 16 static pages, editorial enabled and legacy CMS). Tests cover homepage latest and Travelogue lists, navigation, archive, sitemap, editorial attribution, and one inventory request per build. Local testing used a source snapshot without binary assets; real CMS build and visual QA at desktop/mobile widths remain pending. Existing assets are unchanged.

## HTTPS search redirect (pending review/deployment)
- Reproduced Chrome's warning: live HTTPS `/search?q=Langtang` returned 301 with `Location: http://sulavyatra.com/search/?q=Langtang`; slash URL returned 200. Category and legacy redirects also downgraded to HTTP. Nginx is behind Coolify's TLS-terminating proxy.
- Fix: relative Nginx redirects (`absolute_redirect off;`), direct `/search/` form actions and search links, plus CI regression checks of redirect Location and query preservation. No certificate, proxy, CMS or database changes. Smoke tests passed in both fixture modes (17/16 pages); Nginx runtime checks are in CI and still need to run, since Docker/Nginx are unavailable in the local workspace.

## Editorial profile permalinks (pending review and separate CMS update)
- CMS admin v1.1.0 displays the actual public Astro URL for each published, unprotected editorial profile, including a View public profile row action. Draft/private/protected profiles have no link. No CMS public routing, API or permission changes.
- Confirmed live API returned both published editorial profiles; a newly published profile was not available on the live static frontend before a rebuild. The profile route includes all published profiles, even those with zero articles. Added fixture coverage for that case; both fixture builds passed (18/16 pages), including the no-article profile canonical and sitemap. PHP helper/link regression checks are configured in CI; local PHP and staging CMS are unavailable, so runtime validation is pending. Updating the MU plugin separately is necessary; a frontend redeploy alone cannot modify the CMS admin.

## Manual website publishing (implementation for review)
- Added a standalone publishing MU plugin with an administrator-only dashboard, immutable pending-change records, forced Coolify rebuild, deployment status and fail-closed recovery. No automatic deployment or credentials in Git. The static search index shares the article inventory and no longer searches live CMS content.
- Offline Astro smoke tests passed in both editorial and legacy modes with static search, route consistency and one inventory request per build. Local source snapshot does not include binary assets. GitHub CI passed PHP lint and publishing state-machine mock tests. The Nginx readiness probe encountered a connection reset during startup; added bounded retry for transient startup errors plus a static index HTTP check. Live Coolify/staging CMS remain untested. A real deployment and separate CMS installation/configuration are still required.
- First review and merge the PR; deploy Astro and validate search. Then configure a scoped CMS-side Coolify API token, separately install the linted publishing MU plugin, and verify a controlled forced content build. Do not enable automatic deployment for CMS changes.

## Next actions
1. Review the HTTPS redirect fix, merge and redeploy through Coolify. Verify live search from homepage, search page and 404; check slashless and legacy HTTPS URLs with `curl -I`. Verify responsive Travelogue navigation, article attribution, contributor page and sitemap. If lists appear stale after future publications, confirm WordPress publication date and that a successful frontend rebuild occurred.
2. Verify live newsletter, canonical metadata, HTTP 404 and redirects. Review missing legal pages and policy copy; test newsletter RLS/abuse controls, consent and unsubscribe before campaigns; export existing live MU plugins separately; add category/archive pagination beyond current display limits; review dependencies and performance with measured data.
3. Validate the manual publishing panel; retain intentional batch publishing rather than automatic rebuilds for now. Long-term: design hotel/stay inventory and activity-provider integrations as separate authenticated services when requirements are clear.
