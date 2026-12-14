/** Normal non-breaking space, before `:` and between a number and its unit. */
const NBSP = '\u00A0';
/** Narrow non-breaking space, before `; ! ?` and inside guillemets (Swiss French typography). */
const NNBSP = '\u202F';
const FENCE_PATTERN = /^\s*(```|~~~)/;
const UNITS = ['CHF', 'points?', 'coups?', 'cartouches?', 'passes?', 'mètres?', 'ans', 'km', 'cm', 'mm', 'm', 'h', '%'];
const NUMBER_UNIT_PATTERN = new RegExp(`(\\d) (${UNITS.join('|')})(?![\\p{L}\\d])`, 'gu');

function applyToText(text: string): string {
    return text
        .replace(/&nbsp;/g, NBSP)
        .replace(/(\S) :/g, `$1${NBSP}:`)
        .replace(/(\S) ([;!?»])/g, `$1${NNBSP}$2`)
        .replace(/« /g, `«${NNBSP}`)
        .replace(NUMBER_UNIT_PATTERN, `$1${NBSP}$2`);
}

function applyToLine(line: string): string {
    return line
        .split(/(`[^`]*`)/)
        .map((part, index) => (index % 2 === 1 ? part : applyToText(part)))
        .join('');
}

/**
 * Applies Swiss French typography rules to markdown: a non-breaking space before `:` and between
 * a number and its unit, a narrow non-breaking space before `; ! ? »` and after `«`. Code blocks and inline code are left untouched.
 */
export function applyFrenchTypography(markdown: string): string {
    let inFence = false;

    return markdown
        .split('\n')
        .map((line) => {
            if (FENCE_PATTERN.test(line)) {
                inFence = !inFence;

                return line;
            }

            return inFence ? line : applyToLine(line);
        })
        .join('\n');
}
