import type { APIRoute } from "astro";
import { getAllPosts, getFeaturedImage, getPrimaryCategory, stripHtml, truncateText } from "../lib/wordpress";

export const prerender = true;

export const GET: APIRoute = async () => {
  // The route and article pages use the same cached inventory during a build.
  // Include only public display/search fields, not the raw REST payload.
  const index = (await getAllPosts()).map((post) => ({
    slug: post.slug,
    title: stripHtml(post.title.rendered),
    excerpt: truncateText(stripHtml(post.excerpt?.rendered || "").replace(/\[\.\.\.\]/g, ""), 120),
    category: getPrimaryCategory(post),
    categories: (post._embedded?.["wp:term"]?.[0] || []).map((term) => stripHtml(term.name)).join(" "),
    image: getFeaturedImage(post) || "",
    text: stripHtml((post.content?.rendered || "").replace(/<[^>]*>/g, " ")),
  }));
  return new Response(JSON.stringify(index), { headers: { "Content-Type": "application/json; charset=utf-8" } });
};
