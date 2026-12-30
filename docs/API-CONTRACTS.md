# API contracts

Base: PUBLIC_WORDPRESS_URL (defaults to https://cms.sulavyatra.com). Never put admin credentials into the static frontend.

| Endpoint | Purpose |
|---|---|
| GET /wp-json/wp/v2/posts?...&_embed | published articles and embedded terms, author, media; pagination via X-WP-TotalPages |
| GET /wp-json/wp/v2/categories | category list |
| GET /wp-json/sulav-yatra/v1/seo/:slug | Rank Math post metadata |
| GET /wp-json/sulav-yatra/v1/seo/category/:slug | category name, category_heading, description, SEO |
| GET /wp-json/sulav-yatra/v1/authors | legacy published-author profiles |
| GET /wp-json/sulav-yatra/v1/editorial-profiles | new public editorial identities, published only (404 allowed before plugin install) |

The new plugin extends published WP post responses with editorial_profile (null or a profile). Its fields: id, slug, name, description, avatar, website and acf with rich_author_bio, author_role, location and specific social links. The name/slug must be approved and the slug URL-safe. No account id, email or authentication credentials are part of this independent identity. The legacy endpoint is filtered to public fields by the new plugin. Until it is installed the existing live API still needs privacy verification; removing a field from Astro alone is not enough.

WordPress HTML from trusted editors is rendered for articles/categories. Profile bio is rendered as plain text in the frontend, and the new API sanitizes provided markup. Search query and results are rendered as DOM text, not HTML strings.

## Newsletter
Frontend src/components/homepage/Newsletter.astro uses src/lib/supabase.ts with PUBLIC_SUPABASE_URL and PUBLIC_SUPABASE_PUBLISHABLE_KEY. Inserts into newsletter_subscribers with normalized email, source and metadata. The existing database is managed separately; verify anonymous insert-only, no read/update/delete, and uniqueness. Never expose the service-role/secret key. This does not send email or implement double opt-in, unsubscribe, bot/rate limiting or a campaign tool; design those before sending campaigns. Don't make live test subscriber inserts without approval.
