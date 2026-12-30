import { WORDPRESS_URL } from "./config";
import type { WordPressPost } from "../types/wordpress";

export interface PublicProfile {
  id: number;
  slug: string;
  name: string;
  description?: string;
  website?: string;
  avatar?: string;
  acf?: {
    rich_author_bio?: string;
    instagram_link?: string;
    facebook_link?: string;
    youtube_link?: string;
    tiktok_link?: string;
    author_role?: string;
    location?: string;
  };
}

const api = `${WORDPRESS_URL}/wp-json/sulav-yatra/v1`;

function validProfile(value: unknown): value is PublicProfile {
  if (!value || typeof value !== "object") return false;
  const p = value as PublicProfile;
  return Number.isInteger(p.id) && typeof p.name === "string" && !!p.name.trim()
    && typeof p.slug === "string" && /^[a-z0-9][a-z0-9-]*$/.test(p.slug);
}

export function editorialProfile(post: WordPressPost): PublicProfile | null {
  return validProfile(post.editorial_profile) ? post.editorial_profile : null;
}

async function profiles(endpoint: string, optional = false): Promise<PublicProfile[]> {
  const response = await fetch(`${api}/${endpoint}`);
  if (optional && response.status === 404) return [];
  if (!response.ok) throw new Error(`Failed to load ${endpoint}: ${response.status}`);
  const data = await response.json();
  if (!Array.isArray(data) || !data.every(validProfile)) throw new Error(`Invalid ${endpoint} response`);
  return data;
}

export const getEditorialProfiles = () => profiles("editorial-profiles", true);
export const getLegacyAuthors = () => profiles("authors");
