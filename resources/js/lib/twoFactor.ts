/**
 * Split a TOTP secret key into blocks of four characters so it can be read
 * and typed by hand. The raw key (without spaces) is what gets copied.
 */
export function formatSecretKey(secretKey: string): string {
    return (secretKey.replace(/\s+/g, '').match(/.{1,4}/g) ?? []).join(' ');
}

/**
 * Text content offered when the user copies or downloads recovery codes.
 */
export function recoveryCodesToText(appName: string, recoveryCodes: string[]): string {
    return [`${appName} – codes de récupération (authentification à deux facteurs)`, '', ...recoveryCodes, ''].join('\n');
}
