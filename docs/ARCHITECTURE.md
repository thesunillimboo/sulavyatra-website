# Architecture

## Boundaries
- **Astro** builds static HTML at deployment from public WordPress REST data. Nginx serves the result. Browser search reads the public WordPress REST endpoint directly.
- **WordPress** is the source of truth for articles, category headings, Rank Math metadata, media and editorial profiles. The deployed theme is not the public frontend. Allow access to CMS media and APIs while keeping HTML pages noindex.
- **Supabase** is the current subscriber store. Public browser inserts are allowed only through constrained database policies. Business email is separate (Zoho); newsletter delivery, confirmation and unsubscribe are not implemented by the subscription form.
- **GitHub** is the source of code and working documentation. Existing live CMS MU plugins are not mirrored yet. New editorial plugin lives under wordpress/mu-plugins and has its own installation step.

## Public routes
| URL | Source |
|---|---|
| / | src/pages/index.astro and homepage components |
| /:article-slug/ | src/pages/[slug].astro, published WP post |
| /category/:slug/ | src/pages/category/[slug].astro; CMS category heading, SEO and posts |
| /author/:slug/ | legacy WordPress users, existing stable public identity |
| /contributors/:slug/ | independent public editorial profile, no account |
| /articles/ | recent articles, currently 24 |
| /search/?q=... | client-side CMS search; noindex |
| /404.html | shared error page returned with HTTP 404 by Nginx |

Static routes take precedence. Avoid reserved slugs (articles, search, contact, partner, contribute, category, author, contributors etc.). Existing root category URLs redirect to the corresponding category routes; /travel-partners redirects to /partner/. No CMS host should appear as the canonical for frontend content.

## Security and scaling
The CMS trusted-editor HTML boundary is important: article and category templates render editorial HTML as HTML. Keep editorial permissions restricted; public search uses text nodes. API responses for profiles are a deliberate whitelist. Raw private user ACF fields must not be exposed.
Static article inventory is paginated and cached during a production build. The homepage and category pages still use bounded queries; full archive pagination and request consolidation are future work.
Future hotel occupancy, reservations and provider API access should use a dedicated authenticated service, tenant isolation and explicit access control. Don't couple it to the newsletter or WP user model.
