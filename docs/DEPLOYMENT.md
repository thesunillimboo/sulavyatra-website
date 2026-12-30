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
