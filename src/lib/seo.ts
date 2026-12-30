import { SITE } from "../config/site";
import { WORDPRESS_URL } from "./config";

export function canonicalFor(path: string, override?: string): string {
  const fallback = new URL(path, SITE.url);
  let result = fallback;
  if (override) {
    try {
      const candidate = new URL(override, SITE.url);
      if (/^https?:$/.test(candidate.protocol) && candidate.origin !== new URL(WORDPRESS_URL).origin) {
        result = candidate;
      }
    } catch { /* use the public route */ }
  }
  if (result.origin === SITE.url) {
    result.hash = "";
    result.search = "";
    if (!result.pathname.endsWith("/")) result.pathname += "/";
  }
  return result.href;
}

export function safeJsonLd(value: unknown): string {
  return JSON.stringify(value).replace(/</g, "\\u003c");
}
