# Sulav Yatra

Independent Nepal travel guides, cultural stories and practical travel information. The public website is built with Astro and a headless WordPress CMS.

## Start here
- [AGENTS.md](AGENTS.md): agent instructions and file map
- [PROGRESS.md](PROGRESS.md): current state and next actions
- [Architecture](docs/ARCHITECTURE.md) · [Publishing](docs/PUBLISHING.md) · [API contracts](docs/API-CONTRACTS.md) · [Deployment](docs/DEPLOYMENT.md)

## Local development
Requires Node 22.12+ and npm. From the project root:

```sh
npm ci
cp .env.example .env
# Set your own public Supabase values in .env.
npm run dev
```

Open the local URL printed by Astro. The standard CMS URL is public and configurable; local edits do not publish to it.

```sh
npm run test:smoke  # synthetic CMS, no production credentials
npm run build       # builds against the configured CMS
npm run preview     # local preview only
```

Production uses the committed Dockerfile, static files and Nginx, exposed on port 80. See deployment notes before changing infrastructure. The editorial MU plugin is tracked here but is deployed separately to WordPress.
