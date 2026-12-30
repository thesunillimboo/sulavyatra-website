// @ts-check
import { defineConfig } from "astro/config";
import sitemap from "@astrojs/sitemap";

export default defineConfig({
  site: "https://sulavyatra.com",
  integrations: [sitemap({ filter: (page) => !["/search", "/404", "/category/uncategorized"].includes(new URL(page).pathname.replace(/\/$/, "")) })],
  devToolbar: {
    enabled: false,
  },
  vite: {
    server: {
      allowedHosts: ["sulavyatra.com", "www.sulavyatra.com"],
    },
  },
});
