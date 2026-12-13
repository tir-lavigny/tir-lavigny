import {
    InvalidDomainError,
    NotSupportedError,
    PasskeyExistsError,
    ServerError,
    UnexpectedResponseError,
    UserCancelledError,
    type PasskeyError,
} from '@laravel/passkeys';

const GENERIC_ERROR_MESSAGE = "L'opération avec la clé d'accès a échoué. Veuillez réessayer.";

/**
 * Translate a passkey client error to French.
 *
 * The @laravel/passkeys client builds its error messages in English. Server errors carry
 * the message of Laravel's JSON response, which is already localized, so it is kept.
 */
export function passkeyErrorMessage(error: PasskeyError): string {
    if (error instanceof UserCancelledError) {
        return "L'opération avec la clé d'accès a été annulée ou a expiré.";
    }

    if (error instanceof PasskeyExistsError) {
        return "Cet appareil est déjà enregistré comme clé d'accès.";
    }

    if (error instanceof NotSupportedError) {
        return "Les clés d'accès ne sont pas prises en charge par ce navigateur.";
    }

    if (error instanceof InvalidDomainError) {
        return "Les clés d'accès ne peuvent pas être utilisées sur ce domaine.";
    }

    if (error instanceof ServerError) {
        if (error.status === 429) {
            return 'Trop de tentatives. Veuillez réessayer dans une minute.';
        }

        return error.message.startsWith('Request failed with status') ? GENERIC_ERROR_MESSAGE : error.message;
    }

    if (error instanceof UnexpectedResponseError) {
        return 'Votre session a peut-être expiré. Rechargez la page puis réessayez.';
    }

    return GENERIC_ERROR_MESSAGE;
}
