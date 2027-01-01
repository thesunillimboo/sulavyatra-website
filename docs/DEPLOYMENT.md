# Deployment and rollback

## Frontend — Coolify
- Repository: thesunillimboo/sulavyatra-website; production branch main.
- Build pack: Dockerfile, path /Dockerfile, base directory repository root, exposed port 80. Node 22 builder runs npm ci and npm run build; Nginx serves dist. Do not use npm run preview for production.
- Build-time environment: PUBLIC_WORDPRESS_URL (optional), PUBLIC_SUPABASE_URL, PUBLIC_SUPABASE_PUBLISHABLE_KEY. Set as build variables, not merely runtime variables. Values are public client configuration, never a service-role key. Keep .env local; .env.example is placeholders.
- Validate npm run test:smoke and review changes before merging. Rebuild after publishing WP content; static pages won't update otherwise. Check homepage, article and category, contributor, search, newsletter with an agreed test email, sitemap, robots, and real 404. Verify old URLs redirect 301 and no CMS canonical leaks.
- Coolify terminates HTTPS; Nginx listens on internal HTTP port 80. Keep `absolute_redirect off;` in nginx.conf so trailing-slash and legacy redirects retain the visitor's secure origin. Search forms and links should use `/search/` directly. After redeployment, `curl -I 'https://sulavyatra.com/search?q=Langtang'` should report a relative or HTTPS Location, never HTTP. The slash URL should return 200.
- Rollback: in Coolify choose the last successful deployment/commit. Revert a faulty merged change by PR if necessary. Do not delete the current working container or restart the entire droplet just to retry a build.

## WordPress MU plugin (separate installation)
The repo's wordpress/mu-plugins/sulav-yatra-editorial.php is a new standalone plugin. It does not replace sulav-yatra-api.php or sulav-yatra-seo-api.php. Never place it into the Astro container expecting WordPress to load it.

1. Backup CMS database and MU plugin files; verify staging or schedule a safe test. Check current plugin directory and existing filenames with `cd /var/www/html/wp-content/mu-plugins && ls -la` in the WordPress container.
2. Transfer the reviewed plugin source to that directory using the approved CMS shell/file access method; lint the staged PHP using `php -l sulav-yatra-editorial.php` before activation. MU plugins load automatically when the .php file is present, so use a non-PHP temporary filename until lint passes and move it into place.
3. Verify CMS admin, /wp-json/sulav-yatra/v1/editorial-profiles, existing authors and SEO endpoints, and the optional editorial_profile field for published posts. Verify a draft/private profile isn't returned and legacy email is not returned. No new login should be created.
4. Rollback plugin by moving its PHP file out of the active MU plugin directory (retain a backup); this removes new API exposure and restores default frontend bylines on the next rebuild. Profile records remain in WordPress, so do not delete them as a rollback shortcut. Coordinate frontend rollback/rebuild too.

The existing live WordPress plugins must be exported and reviewed separately before changing them.

## Incidents
Previous Nixpacks deployment failed at Nix dependency downloads/timeouts, before application compilation. The committed Dockerfile avoids that path. If all sites go down, inspect server memory, disk, container health and recent logs before issuing disruptive commands. Upgrade based on measured limits, not a single CPU spike. Keep production services running whenever possible.

## Manual publishing panel — separate CMS setup

After the frontend PR is merged and its checks pass, deploy the frontend and separately install the new **wordpress/mu-plugins/sulav-yatra-publishing.php** (do not replace either existing API plugin or the editorial plugin). Backup the CMS database and MU plugins; lint the file before moving it into place. The panel uses ordinary non-autoloaded WordPress options; no table migration or scheduled job is needed.

Configure these **runtime environment variables on the WordPress/CMS container**, not on Astro; alternatively define the same names as constants in the CMS's server-side wp-config.php:
- `SULAV_YATRA_COOLIFY_API_URL`: the trusted HTTPS Coolify API base ending in `/api/v1` (for Sunil's self-hosted dashboard, `https://snl.nepalifx.com/api/v1`).
- `SULAV_YATRA_COOLIFY_APP_UUID`: the UUID of the **Astro frontend application**, copied from its Coolify deployment webhook/settings, not the WordPress service.
- `SULAV_YATRA_COOLIFY_TOKEN`: a dedicated Coolify bearer token with only required **read** and **deploy** permissions. Do not paste the token into chat, GitHub, frontend env, URLs, logs, or the WordPress database. Limit the token's team/resource scope and API IP allowlist if supported; a team-wide deploy token can affect other resources. If you cannot limit the token sufficiently, review that risk before enabling the integration.

Enable API access in Coolify if needed. Verify the installed Coolify version supports POST deployment requests, the application deployment list and deployment lookup using the [Coolify API docs](https://coolify.io/docs/api/endpoints/deployments/deploy-by-tag-or-uuid). The plugin deliberately fails closed when API responses are uncertain; it does not automatically fall back to GET or retry a mutating request. A preflight read can be tested independently with the token securely supplied in the CMS environment. Never print the token.

Before activating on production: PHP lint, run the PHP mock test, validate the panel on staging with a staging app/token, confirm a non-admin cannot use it, verify publish/refresh/failure/recovery, and confirm one forced build changes the public site even without a Git commit. Reserve a quiet deployment window on the shared droplet. For rollback, remove only the publishing MU plugin from the active directory and revoke its dedicated token; keep existing CMS/frontend services and pending option records intact.
