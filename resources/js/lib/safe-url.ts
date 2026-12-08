const ALLOWED_PROTOCOLS = new Set(['http:', 'https:', 'mailto:', 'tel:']);
const BLOCKED_PROTOCOLS = ['javascript:', 'vbscript:', 'file:', 'blob:'];

export interface SafeUrlOptions {
    allowDataImage?: boolean;
}

export function safeUrl(value: string | null | undefined, options: SafeUrlOptions = {}): string | undefined {
    if (typeof value !== 'string') {
        return undefined;
    }

    const url = value.trim();

    if (url === '') {
        return undefined;
    }

    const normalized = url.replace(/[\u0000-\u0020\u007f]+/g, '').toLowerCase();

    if (normalized.startsWith('data:')) {
        return options.allowDataImage && /^data:image\/(?:png|jpe?g|gif|webp|avif);/i.test(normalized) ? url : undefined;
    }

    if (BLOCKED_PROTOCOLS.some((protocol) => normalized.startsWith(protocol))) {
        return undefined;
    }

    const scheme = normalized.match(/^([a-z][a-z0-9+.-]*):/);

    if (scheme) {
        return ALLOWED_PROTOCOLS.has(`${scheme[1]}:`) ? url : undefined;
    }

    return url;
}
