import type { GuideDocument } from '@/contents/newcomers/index';

export interface SearchSegment {
    text: string;
    match: boolean;
}

export interface GuideSearchResult {
    document: GuideDocument;
    title: SearchSegment[];
    description: SearchSegment[];
    snippet: SearchSegment[] | null;
}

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

export function searchGuide(documents: GuideDocument[], query: string, limit = 8): GuideSearchResult[] {
    const normalizedQuery = normalizeSearch(query.trim());
    const terms = normalizedQuery === '' ? [] : normalizedQuery.split(/\s+/).filter(Boolean);

    if (terms.length === 0) {
        return documents.slice(0, 6).map((document) => resultFor(document, terms));
    }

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
        .map((result) => resultFor(result.document, terms));
}

function resultFor(document: GuideDocument, terms: string[]): GuideSearchResult {
    const titleMatched = terms.some((term) => termMatches(normalizeSearch(document.title), term));
    const descriptionMatched = terms.some((term) => termMatches(normalizeSearch(document.description ?? ''), term));
    const contentMatched = terms.some((term) => termMatches(normalizeSearch(plainText(document.content)), term));

    return {
        document,
        title: highlightText(document.title, terms),
        description: highlightText(document.description ?? '', terms),
        snippet: !titleMatched && !descriptionMatched && contentMatched ? contentSnippet(document.content, terms) : null,
    };
}

export function highlightText(text: string, terms: string[]): SearchSegment[] {
    if (text === '') {
        return [];
    }

    if (terms.length === 0) {
        return [{ text, match: false }];
    }

    const parts = text.split(/([\p{L}\p{N}]+)/u);
    const segments: SearchSegment[] = [];

    parts.forEach((part, index) => {
        if (part === '') {
            return;
        }

        const match = index % 2 === 1 && terms.some((term) => termMatches(part, term));
        const last = segments[segments.length - 1];

        if (last && last.match === match) {
            last.text += part;

            return;
        }

        segments.push({ text: part, match });
    });

    return segments;
}

function contentSnippet(content: string, terms: string[]): SearchSegment[] | null {
    const text = plainText(content);
    const words = text.matchAll(/[\p{L}\p{N}]+/gu);

    for (const word of words) {
        if (!terms.some((term) => termMatches(word[0], term))) {
            continue;
        }

        const index = word.index ?? 0;
        let start = Math.max(0, index - 45);
        let end = Math.min(text.length, index + word[0].length + 75);

        if (start > 0) {
            const space = text.indexOf(' ', start);

            if (space !== -1 && space < index) {
                start = space + 1;
            }
        }

        if (end < text.length) {
            const space = text.lastIndexOf(' ', end);

            if (space > index + word[0].length) {
                end = space;
            }
        }

        const segments = highlightText(text.slice(start, end), terms);

        if (start > 0) {
            segments.unshift({ text: '… ', match: false });
        }

        if (end < text.length) {
            segments.push({ text: ' …', match: false });
        }

        return segments;
    }

    return null;
}

function termMatches(text: string, term: string): boolean {
    const normalizedText = normalizeSearch(text);
    const normalizedTerm = singularize(term);

    if (term.length <= 3) {
        return (normalizedText.match(/[\p{L}\p{N}]+/gu) ?? []).some((word) => singularize(word) === normalizedTerm);
    }

    if (normalizedText.includes(term)) {
        return true;
    }

    const threshold = term.length >= 8 ? 2 : 1;

    return normalizedText.split(/\s+/).some((word) => {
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
