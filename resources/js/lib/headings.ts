export interface TocHeading {
    id: string;
    text: string;
    depth: number;
}

export function extractHeadings(markdown: string): TocHeading[] {
    const headings: TocHeading[] = [];
    const counts = new Map<string, number>();
    const used = new Set<string>();
    let inFence = false;

    for (const line of markdown.split(/\r?\n/)) {
        if (/^\s*(```|~~~)/.test(line)) {
            inFence = !inFence;
            continue;
        }

        if (inFence) {
            continue;
        }

        const match = line.match(/^(#{1,6})\s+(.+?)\s*$/);

        if (!match) {
            continue;
        }

        const depth = match[1].length;

        if (depth < 2 || depth > 3) {
            reserveHeadingId(match[2], counts, used);
            continue;
        }

        const slug = slugifyHeading(headingText(match[2]));
        const id = nextHeadingId(slug, counts, used);

        if (!id) {
            continue;
        }

        headings.push({
            id,
            text: headingText(match[2]),
            depth,
        });
    }

    return headings;
}

function reserveHeadingId(text: string, counts: Map<string, number>, used: Set<string>): void {
    const slug = slugifyHeading(headingText(text));

    if (slug) {
        nextHeadingId(slug, counts, used);
    }
}

function nextHeadingId(slug: string, counts: Map<string, number>, used: Set<string>): string | null {
    if (!slug) {
        return null;
    }

    let count = counts.get(slug) ?? 0;
    let id = count === 0 ? slug : `${slug}-${count}`;

    while (used.has(id)) {
        count++;
        id = `${slug}-${count}`;
    }

    counts.set(slug, count + 1);
    used.add(id);

    return id;
}

function headingText(text: string): string {
    return text
        .replace(/\s+#+\s*$/, '')
        .replace(/!\[([^\]]*)\]\([^)]*\)/g, '$1')
        .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
        .replace(/[`*_~]/g, '')
        .replace(/<[^>]+>/g, '')
        .trim();
}

export function toAsciiSlug(slug: string): string {
    return slug.normalize('NFD').replace(/\p{M}/gu, '').replace(/œ/g, 'oe').replace(/æ/g, 'ae').replace(/ß/g, 'ss');
}

function slugifyHeading(text: string): string {
    let slug = toAsciiSlug(text.toLowerCase().trim())
        .replace(/\s+/g, '-')
        .replace(/[^\p{L}\p{M}\p{Nd}\p{Nl}_-]+/gu, '')
        .replace(/-{2,}/g, '-')
        .replace(/^(?:\p{M}+|-+)+|-+$/gu, '');

    if (/^[0-9]/.test(slug)) {
        slug = `_${slug}`;
    }

    return slug;
}
