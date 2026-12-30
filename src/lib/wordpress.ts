import type { WordPressPost } from "../types/wordpress";
import { WORDPRESS_URL } from "./config";

const WORDPRESS_API = `${WORDPRESS_URL}/wp-json/wp/v2`;
const SULAV_YATRA_API = `${WORDPRESS_URL}/wp-json/sulav-yatra/v1`;

export async function getLatestPosts(limit = 4): Promise<WordPressPost[]> {
  const response = await fetch(
    `${WORDPRESS_API}/posts?per_page=${limit}&orderby=date&order=desc&_embed`,
  );

  if (!response.ok) {
    throw new Error("Failed to fetch latest WordPress posts");
  }

  return response.json();
}

let inventory: Promise<WordPressPost[]> | undefined;

async function fetchPostInventory(limit?: number): Promise<WordPressPost[]> {
  const posts: WordPressPost[] = [];
  const perPage = Math.min(limit ?? 100, 100);
  if (perPage <= 0) return posts;
  for (let page = 1; ; page++) {
    const response = await fetch(
      `${WORDPRESS_API}/posts?per_page=${perPage}&page=${page}&orderby=date&order=desc&_embed`,
    );
    if (!response.ok) throw new Error(`Failed to fetch WordPress posts page ${page}`);
    const batch: WordPressPost[] = await response.json();
    posts.push(...batch);
    if (limit !== undefined && posts.length >= limit) return posts.slice(0, limit);
    const totalPages = Number(response.headers.get("X-WP-TotalPages") || 0);
    if (batch.length < perPage || (totalPages && page >= totalPages)) return posts;
    if (!totalPages) throw new Error("WordPress pagination header is missing");
  }
}

export function getAllPosts(limit?: number): Promise<WordPressPost[]> {
  if (limit !== undefined) return fetchPostInventory(limit);
  if (import.meta.env.DEV) return fetchPostInventory();
  return inventory ??= fetchPostInventory();
}

export async function getPostBySlug(
  slug: string,
): Promise<WordPressPost | null> {
  const response = await fetch(`${WORDPRESS_API}/posts?slug=${slug}&_embed`);

  if (!response.ok) {
    throw new Error(`Failed to fetch WordPress post: ${slug}`);
  }

  const posts: WordPressPost[] = await response.json();

  return posts[0] || null;
}

export async function getRelatedPosts(
  categorySlug: string,
  currentSlug: string,
  limit = 3,
): Promise<WordPressPost[]> {
  const posts = await getPostsByCategorySlug(categorySlug, limit + 4);

  return posts.filter((post) => post.slug !== currentSlug).slice(0, limit);
}

export async function getCategoryBySlug(slug: string) {
  const response = await fetch(`${SULAV_YATRA_API}/seo/category/${slug}`);

  if (!response.ok) {
    throw new Error(`Failed to fetch category: ${slug}`);
  }

  const category = await response.json();

  if (!category?.found) {
    return null;
  }

  return category;
}

export async function getAllCategories(limit = 100) {
  const response = await fetch(
    `${WORDPRESS_API}/categories?per_page=${limit}&orderby=count&order=desc`,
  );

  if (!response.ok) {
    throw new Error("Failed to fetch categories");
  }

  return response.json();
}

export async function getPostsByCategorySlug(
  slug: string,
  limit = 3,
): Promise<WordPressPost[]> {
  const category = await getCategoryBySlug(slug);

  if (!category) {
    return [];
  }

  const response = await fetch(
    `${WORDPRESS_API}/posts?categories=${category.id}&per_page=${limit}&orderby=date&order=desc&_embed`,
  );

  if (!response.ok) {
    throw new Error(`Failed to fetch posts for category: ${slug}`);
  }

  return response.json();
}

export function stripHtml(html: string): string {
  return html
    .replace(/<[^>]*>/g, "")
    .replace(/&hellip;/g, "...")
    .replace(/&#8230;/g, "...")
    .replace(/&amp;/g, "&")
    .replace(/&nbsp;/g, " ")
    .replace(/\s+/g, " ")
    .trim();
}

export function truncateText(text: string, length = 140): string {
  if (text.length <= length) return text;

  return text.substring(0, length).trim() + "...";
}

export function getFeaturedImage(post: WordPressPost): string | undefined {
  const media = post._embedded?.["wp:featuredmedia"]?.[0];

  return (
    media?.media_details?.sizes?.large?.source_url ||
    media?.media_details?.sizes?.medium?.source_url ||
    media?.source_url
  );
}

export function getPrimaryCategory(post: WordPressPost): string {
  const category = post._embedded?.["wp:term"]?.[0]?.[0];

  return category?.name || "Travel Guide";
}
