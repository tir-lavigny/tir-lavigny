const SECTION_HEADING_PATTERN = /^#{1,3}\s/;
const TERM_HEADING_PATTERN = /^####\s+(.+?)\s*$/;
const FENCE_PATTERN = /^\s*(```|~~~)/;

const collator = new Intl.Collator('fr', { sensitivity: 'base', numeric: true });

interface Definition {
    term: string;
    lines: string[];
}

function trimTrailingBlankLines(lines: string[]): string[] {
    const trimmed = [...lines];

    while (trimmed.length > 0 && trimmed[trimmed.length - 1].trim() === '') {
        trimmed.pop();
    }

    return trimmed;
}

/**
 * Sorts the definitions of a section alphabetically. A definition starts with
 * a `####` term heading and owns every following line until the next term.
 * Lines before the first term stay on top.
 */
function sortSection(lines: string[]): string[] {
    const leadingLines: string[] = [];
    const definitions: Definition[] = [];

    for (const line of lines) {
        const term = line.match(TERM_HEADING_PATTERN)?.[1];

        if (term !== undefined) {
            definitions.push({ term, lines: [line] });
        } else if (definitions.length > 0) {
            definitions[definitions.length - 1].lines.push(line);
        } else {
            leadingLines.push(line);
        }
    }

    if (definitions.length < 2) {
        return lines;
    }

    definitions.sort((a, b) => collator.compare(a.term, b.term));

    const sortedLines = definitions.flatMap((definition, index) => [...(index > 0 ? [''] : []), ...trimTrailingBlankLines(definition.lines)]);

    return [...leadingLines, ...sortedLines, ''];
}

/**
 * Sorts `####` term headings A–Z within each `#`/`##`/`###` section of a markdown document.
 */
export function sortDefinitions(markdown: string): string {
    const sections: string[][] = [[]];
    let inFence = false;

    for (const line of markdown.split(/\r?\n/)) {
        if (FENCE_PATTERN.test(line)) {
            inFence = !inFence;
        }

        if (!inFence && SECTION_HEADING_PATTERN.test(line)) {
            sections.push([line]);
        } else {
            sections[sections.length - 1].push(line);
        }
    }

    return sections
        .filter((section) => section.length > 0)
        .flatMap((section) => {
            if (!SECTION_HEADING_PATTERN.test(section[0])) {
                return section;
            }

            const [heading, ...body] = section;

            return [heading, ...sortSection(body)];
        })
        .join('\n');
}
