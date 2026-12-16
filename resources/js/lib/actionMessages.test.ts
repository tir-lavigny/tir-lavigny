import { beforeEach, describe, expect, it, vi } from 'vitest';
import { showActionMessages, showValidationErrors } from './actionMessages';

const { toast } = vi.hoisted(() => ({ toast: { success: vi.fn(), warning: vi.fn(), error: vi.fn() } }));

vi.mock('vue-sonner', () => ({ toast }));

beforeEach(() => vi.clearAllMocks());

describe('showActionMessages', () => {
    it.each(['success', 'warning', 'error'] as const)('shows a %s message with its own style only', (type) => {
        showActionMessages({ [type]: 'Message' });

        (['success', 'warning', 'error'] as const).forEach((other) => {
            expect(toast[other]).toHaveBeenCalledTimes(other === type ? 1 : 0);
        });
        expect(toast[type]).toHaveBeenCalledWith('Message');
    });
});

describe('showValidationErrors', () => {
    it('lists the distinct errors of a back office page in one toast', () => {
        showValidationErrors({ name: 'Nom requis.', email: 'Email requis.', other: 'Nom requis.' }, 'backOffice/Users/Create');

        expect(toast.error).toHaveBeenCalledExactlyOnceWith('Veuillez vérifier les informations saisies.', {
            description: 'Nom requis. Email requis.',
        });
    });

    it('limits the number of listed errors', () => {
        showValidationErrors({ a: 'A.', b: 'B.', c: 'C.', d: 'D.', e: 'E.' }, 'backOffice/Users/Create');

        expect(toast.error).toHaveBeenCalledWith(expect.any(String), { description: 'A. B. C. (+2)' });
    });

    it.each(['action', 'document', 'settings'])('shows a refusal sent as "%s" without asking to check the input', (key) => {
        showValidationErrors({ [key]: 'Cette facture est déjà payée.' }, 'backOffice/Invoicing/Invoices/Show');

        expect(toast.error).toHaveBeenCalledExactlyOnceWith('Cette facture est déjà payée.');
    });

    it('keeps refusals apart from the fields to correct', () => {
        showValidationErrors({ action: 'Action refusée.', amount: 'Montant requis.' }, 'backOffice/Invoicing/Invoices/Show');

        expect(toast.error).toHaveBeenCalledTimes(2);
        expect(toast.error).toHaveBeenCalledWith('Action refusée.');
        expect(toast.error).toHaveBeenCalledWith('Veuillez vérifier les informations saisies.', { description: 'Montant requis.' });
    });

    it('stays silent outside the back office', () => {
        showValidationErrors({ email: 'Identifiants invalides.' }, 'auth/Login');

        expect(toast.error).not.toHaveBeenCalled();
    });
});
