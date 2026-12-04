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

            if (!terms.every((term) => termMatches(searchable, term))) {
                return null;
            }

            const score = terms.reduce((total, term) => {
                let termScore = 0;

                if (title.startsWith(term)) {
                    termScore += 100;
                } else if (termMatches(title, term)) {
                    termScore += 60;
                }

                if (termMatches(description, term)) {
                    termScore += 30;
                }

                if (termMatches(content, term)) {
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

function termMatches(text: string, term: string): boolean {
    if (text.includes(term)) {
        return true;
    }

    const normalizedTerm = singularize(term);
    const threshold = term.length >= 8 ? 2 : 1;

    return text.split(/\s+/).some((word) => {
        const normalizedWord = singularize(word);

        if (normalizedWord === normalizedTerm || word.startsWith(term)) {
            return true;
        }

        if (term.length < 4 || normalizedWord.length < 3) {
            return false;
        }

        return damerauLevenshtein(normalizedTerm, normalizedWord) <= threshold;
    });
}

function singularize(word: string): string {
    if (word.length > 3 && (word.endsWith('s') || word.endsWith('x'))) {
        return word.slice(0, -1);
    }

    return word;
}

function damerauLevenshtein(left: string, right: string): number {
    const matrix = Array.from({ length: left.length + 1 }, () => Array<number>(right.length + 1).fill(0));

    for (let row = 0; row <= left.length; row++) {
        matrix[row][0] = row;
    }

    for (let column = 0; column <= right.length; column++) {
        matrix[0][column] = column;
    }

    for (let row = 1; row <= left.length; row++) {
        for (let column = 1; column <= right.length; column++) {
            const cost = left[row - 1] === right[column - 1] ? 0 : 1;

            matrix[row][column] = Math.min(matrix[row - 1][column] + 1, matrix[row][column - 1] + 1, matrix[row - 1][column - 1] + cost);

            if (row > 1 && column > 1 && left[row - 1] === right[column - 2] && left[row - 2] === right[column - 1]) {
                matrix[row][column] = Math.min(matrix[row][column], matrix[row - 2][column - 2] + 1);
            }
        }
    }

    return matrix[left.length][right.length];
}
