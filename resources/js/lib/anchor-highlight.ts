export const ANCHOR_HIGHLIGHT_CLASS = 'anchor-highlight';

/**
 * Scrolls to the element and (re)plays the anchor highlight animation on it.
 */
export function highlightAnchor(element: HTMLElement): void {
    const prefersReducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

    element.scrollIntoView?.({ behavior: prefersReducedMotion ? 'auto' : 'smooth', block: 'start' });

    element.classList.remove(ANCHOR_HIGHLIGHT_CLASS);
    void element.offsetWidth;
    element.classList.add(ANCHOR_HIGHLIGHT_CLASS);
    element.addEventListener('animationend', () => element.classList.remove(ANCHOR_HIGHLIGHT_CLASS), { once: true });
}

/**
 * Returns the decoded fragment of the current URL, without the leading `#`.
 */
export function currentHash(): string {
    const hash = window.location.hash.slice(1);

    try {
        return decodeURIComponent(hash);
    } catch {
        return hash;
    }
}

/**
 * Highlights the element targeted by the current URL fragment, if it exists in the given root.
 */
export function highlightCurrentHash(root: ParentNode = document): void {
    const id = currentHash();

    if (!id) {
        return;
    }

    const element = root.querySelector<HTMLElement>(`[id="${CSS.escape(id)}"]`);

    if (element) {
        highlightAnchor(element);
    }
}
