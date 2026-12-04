import type { GuideDocument } from '@/contents/newcomers/index';

export function normalizeSearch(value: string): string {
    return value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
}

export function plainText(content: string): string {
    return content
        .replace(/::[\w-]+(?:\{[^}]*\})?/g, ' ')
        .replace(/^#[A-Za-z][\w-]*\s*$/gm, ' ')
        .replace(/!\[([^\]]*)\]\([^)]*\)/g, '$1')
        .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
        .replace(/^#{1,6}\s+/gm, ' ')
        .replace(/[`*_~>|]/g, ' ')
        .replace(/<[^>]+>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

export function searchableText(document: GuideDocument): string {
    return normalizeSearch([document.title, document.description ?? '', document.slug, plainText(document.content)].join(' '));
}

export function searchGuide(documents: GuideDocument[], query: string, limit = 8): GuideDocument[] {
    const normalizedQuery = normalizeSearch(query.trim());

    if (normalizedQuery === '') {
        return documents.slice(0, 6);
    }

    const terms = normalizedQuery.split(/\s+/).filter(Boolean);

    return documents
        .map((document) => {
            const title = normalizeSearch(document.title);
            const description = normalizeSearch(document.description ?? '');
            const content = normalizeSearch(plainText(document.content));
            const searchable = `${title} ${description} ${normalizeSearch(document.slug)} ${content}`;

            if (!terms.every((term) => searchable.includes(term))) {
                return null;
            }

            const score = terms.reduce((total, term) => {
                let termScore = 0;

                if (title.startsWith(term)) {
                    termScore += 100;
                } else if (title.includes(term)) {
                    termScore += 60;
                }

                if (description.includes(term)) {
                    termScore += 30;
                }

                if (content.includes(term)) {
                    termScore += 10;
                }

                return total + termScore;
            }, 0);

            return { document, score };
        })
        .filter((result): result is { document: GuideDocument; score: number } => result !== null)
        .sort((left, right) => right.score - left.score || left.document.order - right.document.order)
        .slice(0, limit)
        .map((result) => result.document);
}
