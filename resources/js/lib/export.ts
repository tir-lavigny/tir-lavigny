export interface ColumnOption {
    key: string;
    label: string;
    description?: string;
}

export interface ExtraColumn {
    header: string;
    width: number | null;
}

export interface ColorRule {
    match: string;
    color: string;
}

export const moveItem = <T>(items: T[], from: number, offset: number): T[] => {
    const to = from + offset;
    const next = [...items];

    if (from < 0 || from >= items.length || to < 0 || to >= items.length) {
        return next;
    }

    next.splice(to, 0, ...next.splice(from, 1));

    return next;
};

export const appendColumnParams = (params: URLSearchParams, columns: string[], extraColumns: ExtraColumn[]): void => {
    columns.forEach((column) => params.append('columns[]', column));

    extraColumns
        .filter((extra) => extra.header.trim() !== '')
        .forEach((extra, index) => {
            params.set(`extra_columns[${index}][header]`, extra.header.trim());

            if (typeof extra.width === 'number' && extra.width >= 1) {
                params.set(`extra_columns[${index}][width]`, String(extra.width));
            }
        });
};

export const downloadUrl = (url: string): void => {
    const link = document.createElement('a');
    link.href = url;
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    link.remove();
};

/** Mirrors EventExportService::normalize(), which picks the colours in the file. */
const normalizeTitle = (value: string): string =>
    value
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .replace(/[’‘]/g, "'")
        .toLowerCase()
        .replace(/œ/g, 'oe')
        .replace(/æ/g, 'ae')
        .replace(/\s+/g, ' ')
        .trim();

export const findColorRule = (title: string, rules: ColorRule[]): ColorRule | undefined =>
    rules.find((rule) => rule.match.trim() !== '' && normalizeTitle(title).includes(normalizeTitle(rule.match)));
