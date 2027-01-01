# Publishing workflow

## Independent editorial profiles (no CMS access required)
This feature is ready for review in the frontend. The new MU plugin must be installed and tested separately before using it on the live CMS.

1. Confirm the writer's real name, permission to publish, short/full biography, portrait rights, and any approved public links. Confirm editorial role (writer, contributor, editor, reviewer) accurately; credit must match actual work.
2. A trusted WordPress editor opens **Editorial Profiles → Add Editorial Profile**. Title = real name, slug = stable URL-safe name, excerpt = short bio, content = full bio, featured image = approved portrait. The Public profile details fields are optional role, location, website and social links. Do not enter private email or login details.
3. Publish the profile. This exposes its whitelisted data via API, not a WordPress login. No user is created and no password or permission is given. With MU plugin v1.1.0, the edit screen's **Public profile URL** box and the profile list's **View public profile** action show the Astro permalink. Rebuild/redeploy Astro before opening that link, even if no article is assigned. Profiles without articles still have their own page after a successful build. Draft/private/password-protected profiles do not receive a public link.
4. Edit the article using the trusted publisher's existing account. In **Editorial byline**, select the published profile. Save the draft, verify facts, links, images, Rank Math fields, category and preview. The editor's account remains the operational WP author, but public Astro credit uses the selected profile.
5. Once the article is approved, publish and rebuild/deploy Astro. Verify headline, displayed byline, author box, /contributors/:slug/, article list, canonical and Article JSON-LD. Existing /author/:slug pages remain; guest articles do not appear in the operational publisher's public article list.
6. To remove credit, choose Use WordPress author and rebuild. Unpublishing a profile also falls back to the WP author on the next build. Preserve slugs after publishing; changing a slug requires a redirect plan.

The current implementation is one credited identity per article. Multiple authors, separate reviewed-by credit, editorial disclosure UI, preview tokens and automated publishing remain future extensions. A writer's name should not be used for a reviewer or editor unless that is the actual authorship.

## Manual website publishing panel (v1)

The website is static. **Publish** in WordPress makes approved content available to the REST API; it does not update the public Astro pages. The separate **Website Publishing** menu is restricted to administrators. It batches changes and requests one forced rebuild of the existing frontend application, even with no new Git commit.

1. Save or publish articles, editorial profiles and categories in WordPress. Draft-only post saves do not count. The panel also tracks removals and selected metadata/category/author changes.
2. Open **Website Publishing**, review pending items, then click **Publish Changes to Website**. You can rebuild even when no items are tracked (for example, after installation or a media-only update).
3. Refresh deployment status until Coolify confirms the forced build finished. Verify the public article, contributor, archive, search results and sitemap. An unsuccessful or ambiguous request never acknowledges changes. Edits saved during the deployment remain pending for a later build.
4. If the request was interrupted and cannot be refreshed, inspect the correct application's deployments in Coolify. After confirming none are queued or running, use the panel's recovery action. It does not mark pending items published.

No automatic content deployment or separate worker is added. The preflight checks the application's recent deployment statuses and a database lock blocks concurrent panel requests; do not start parallel deployments from Coolify or GitHub. An unrelated deployment might race the preflight. The last-success time is the time the panel verified the successful build, not a guarantee of public availability. Rollback/external builds do not automatically update this tracker.

Pending tracking begins with installation, not historical changes. Public WordPress REST responses and media are still accessible independently of deployment; this is a publishing workflow, not a confidentiality/staging boundary. Existing media files can also change immediately. The static search index is generated from the same post inventory as the article routes; it no longer calls WordPress in visitors' browsers. Search results therefore reflect the last deployed build, even if CMS is offline. Other WordPress fetches during the build are not an atomic database snapshot; avoid editing critical content during a build. Very large sites may eventually need a smaller or segmented index.
