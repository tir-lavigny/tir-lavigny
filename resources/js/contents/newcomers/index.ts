import { parse as parseYaml } from 'yaml';

import { applyFrenchTypography } from './french-typography';
import { sortDefinitions } from './sort-definitions';

export interface GuideDocument {
    slug: string;
    title: string;
    description?: string;
    category?: string;
    order: number;
    content: string;
}

const modules = import.meta.glob<string>('./**/*.md', {
    query: '?raw',
    import: 'default',
    eager: true,
});

function parseDocument(path: string, source: string): GuideDocument {
    const match = source.match(/^---\s*\r?\n([\s\S]*?)\r?\n---\s*(?:\r?\n|$)/);

    const metadata = match ? (parseYaml(match[1]) ?? {}) : {};

    const relativePath = path.replace(/^\.\//, '');

    const slug = relativePath
        .replace(/\/index\.md$/, '')
        .replace(/^index\.md$/, '')
        .replace(/\.md$/, '');

    const body = applyFrenchTypography(match ? source.slice(match[0].length) : source);

    return {
        slug,
        title: metadata.title ?? 'Untitled',
        description: metadata.description,
        category: metadata.category,
        order: metadata.order ?? 999,
        content: metadata.sort_definitions === true ? sortDefinitions(body) : body,
    };
}

const documents: GuideDocument[] = Object.entries(modules)
    .map(([path, source]) => parseDocument(path, source))
    .sort((a, b) => a.order - b.order);

export function getDocuments(): GuideDocument[] {
    return documents;
}

export function getDocument(slug: string): GuideDocument | undefined {
    const normalizedSlug = slug.replace(/^\/+|\/+$/g, '');

    return documents.find((document) => document.slug === normalizedSlug);
}
