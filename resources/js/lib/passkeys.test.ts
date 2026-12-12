import { NotSupportedError, PasskeyError, PasskeyExistsError, ServerError, UserCancelledError } from '@laravel/passkeys';
import { describe, expect, it } from 'vitest';
import { passkeyErrorMessage } from './passkeys';

describe('passkeyErrorMessage', () => {
    it('translates the errors the passkeys client creates in English', () => {
        expect(passkeyErrorMessage(new UserCancelledError())).toBe("L'opération avec la clé d'accès a été annulée ou a expiré.");
        expect(passkeyErrorMessage(new PasskeyExistsError())).toBe("Cet appareil est déjà enregistré comme clé d'accès.");
        expect(passkeyErrorMessage(new NotSupportedError())).toBe("Les clés d'accès ne sont pas prises en charge par ce navigateur.");
    });

    it('keeps the localized message sent by the server', () => {
        expect(passkeyErrorMessage(new ServerError('Le champ nom est obligatoire.', 422))).toBe('Le champ nom est obligatoire.');
    });

    it('replaces English fallbacks with a French message', () => {
        expect(passkeyErrorMessage(new ServerError('Request failed with status 500', 500))).toBe(
            "L'opération avec la clé d'accès a échoué. Veuillez réessayer.",
        );
        expect(passkeyErrorMessage(new ServerError('Too Many Attempts.', 429))).toBe('Trop de tentatives. Veuillez réessayer dans une minute.');
        expect(passkeyErrorMessage(new PasskeyError('An unknown error occurred.'))).toBe(
            "L'opération avec la clé d'accès a échoué. Veuillez réessayer.",
        );
    });
});
