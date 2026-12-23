import { normalizeSearch } from '@/lib/guide-search';

export interface SearchableOption {
    value: string;
    label: string;
    /** Shown after the label and searched with it, an email for instance. */
    detail?: string | null;
}

/** Every word typed must be in the option, in any order and whatever the accents. */
export function matchingOptions(options: SearchableOption[], search: string): SearchableOption[] {
    const words = normalizeSearch(search).split(/\s+/).filter(Boolean);

    return options.filter((option) => {
        const text = normalizeSearch(`${option.label} ${option.detail ?? ''}`);

        return words.every((word) => text.includes(word));
    });
}
