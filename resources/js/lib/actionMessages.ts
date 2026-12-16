import type { Errors, FlashData } from '@inertiajs/core';
import { toast } from 'vue-sonner';

const MAX_LISTED_ERRORS = 3;

/**
 * Show the result of an action, as decided by the server with `->with('success' | 'warning' | 'error', ...)`.
 *
 * This is the only place where action results become toasts. A page must not announce a success from `onSuccess`:
 * Inertia also calls it when the server refuses the action and redirects back with an error message.
 */
export function showActionMessages(flash: FlashData): void {
    if (flash.success) toast.success(flash.success);
    if (flash.warning) toast.warning(flash.warning);
    if (flash.error) toast.error(flash.error);
}

/**
 * Tell back office users that their input was rejected, even when no field displays the error.
 * Public and account pages show their errors next to the fields only.
 */
export function showValidationErrors(errors: Errors, component: string | undefined): void {
    if (!component?.startsWith('backOffice/')) {
        return;
    }

    const messages = [...new Set(Object.values(errors).flat())];
    const hiddenCount = messages.length - MAX_LISTED_ERRORS;
    const listed = messages.slice(0, MAX_LISTED_ERRORS).join(' ');

    toast.error('Veuillez vérifier les informations saisies.', {
        description: hiddenCount > 0 ? `${listed} (+${hiddenCount})` : listed,
    });
}
