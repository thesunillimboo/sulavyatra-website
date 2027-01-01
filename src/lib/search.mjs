// Browser-safe search over the deployed article inventory; no CMS requests.
const normalize = (value) => String(value ?? "").normalize("NFKC").toLowerCase();

export function searchArticles(index, query) {
  const words = normalize(query).trim().split(/\s+/).filter(Boolean);
  if (!words.length) return [];
  return index.map((article) => {
    const title = normalize(article.title);
    const category = normalize(article.categories);
    const excerpt = normalize(article.excerpt);
    const text = normalize(article.text);
    let score = 0;
    for (const word of words) {
      if (title.includes(word)) score += 8;
      else if (category.includes(word)) score += 4;
      else if (excerpt.includes(word)) score += 2;
      else if (text.includes(word)) score += 1;
      else return { article, score: 0 };
    }
    return { article, score };
  }).filter(({ score }) => score > 0)
    .sort((a, b) => b.score - a.score)
    .map(({ article }) => article);
}
