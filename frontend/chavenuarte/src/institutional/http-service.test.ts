import { describe, expect, it, vi } from 'vitest';
import { createHttpKeyService } from './http-service';
import type { RequestJson } from './http-service';
import { unrestrictedRules } from '../services/rules';

const member = {
    id: 7,
    name: 'Joana',
    registration: '2024001',
    photoUrl: null,
    role: 'bolsista' as const,
    status: 'active' as const,
    suspendedUntil: null,
    shift: '',
};
const snapshot = {
    data: {
        referenceDate: '2027-03-10T09:00:00',
        currentUser: { ...member, id: 1, role: 'admin' },
        spaces: [],
        keys: [],
        reservations: [
            { id: 1, keyId: 3, status: 'checked_out' },
            { id: 2, keyId: 3, status: 'pending' },
        ],
        movements: [],
        team: [member],
        globalRules: unrestrictedRules(),
        pendingChange: null,
    },
};

function fakeRequest() {
    return vi.fn<RequestJson>(async (path) =>
        path === 'api/v1/dashboard' ? snapshot : { message: 'Feito.' },
    );
}

describe('serviço HTTP do painel', () => {
    it('carrega o painel do servidor e só repassa estados que as telas apresentam', async () => {
        const service = createHttpKeyService(fakeRequest());
        const loaded = await service.load();
        expect(loaded.reservations.map((item) => item.id)).toEqual([1]);
        expect(loaded.pendingChange).toBeNull();
    });

    it('envia a chave com sala nova e regras no contrato da API e recarrega', async () => {
        const request = fakeRequest();
        const service = createHttpKeyService(request);
        const listener = vi.fn();
        service.subscribe(listener);
        await service.stageAdmin({
            type: 'save-key',
            value: {
                code: 'CH-1',
                name: 'Sala',
                description: '',
                spaceId: 4,
                newSpace: { name: 'Ateliê', block: 'B', room: '2' },
                rules: unrestrictedRules(),
                block: { kind: 'temporary', reason: 'Pintura', startsAt: '2027-03-11T08:00', endsAt: '2027-03-12T08:00' },
            },
        });
        expect(request).toHaveBeenCalledWith('api/v1/keys', {
            method: 'POST',
            body: expect.objectContaining({
                code: 'CH-1',
                space_id: null,
                new_space: { name: 'Ateliê', block: 'B', room: '2' },
                block: { kind: 'temporary', reason: 'Pintura', starts_at: '2027-03-11T08:00', ends_at: '2027-03-12T08:00' },
            }),
        });
        expect(request).toHaveBeenLastCalledWith('api/v1/dashboard', { signal: undefined });
        expect(listener).toHaveBeenCalledWith(expect.objectContaining({ message: 'Feito.' }));
    });

    it('separa cargo e situação de acesso ao gerenciar a equipe', async () => {
        const request = fakeRequest();
        const service = createHttpKeyService(request);
        await service.load();
        await service.stageAdmin({ type: 'team-access', userId: 7, role: 'supervisor', status: 'active', suspendedUntil: null });
        expect(request).toHaveBeenCalledWith('api/v1/users/7/role', { method: 'PATCH', body: { role: 'supervisor' } });
        expect(request).not.toHaveBeenCalledWith('api/v1/users/7/access', expect.anything());

        await service.stageAdmin({ type: 'team-access', userId: 7, role: 'unauthorized', status: 'revoked', suspendedUntil: null });
        expect(request).toHaveBeenCalledWith('api/v1/users/7/access', { method: 'PATCH', body: { status: 'revoked' } });
    });

    it('devolve pela retirada aberta da chave e não oferece desfazer', async () => {
        const request = fakeRequest();
        const service = createHttpKeyService(request);
        await service.registerMovement(3, 'return');
        expect(request).toHaveBeenCalledWith('api/v1/reservations/1/return', { method: 'POST', signal: undefined, body: { notes: '' } });
        await expect(service.undoPending('x')).rejects.toThrow('não podem ser desfeitas');
    });

    it('propaga a recusa do servidor sem alterar o estado local', async () => {
        const request = vi.fn<RequestJson>(async () => {
            throw new Error('Mantenha pelo menos um administrador ativo.');
        });
        const service = createHttpKeyService(request);
        await expect(service.stageAdmin({ type: 'archive-key', keyId: 1 })).rejects.toThrow('administrador ativo');
    });
});
