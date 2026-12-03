import type {
    AdminAction,
    DashboardSnapshot,
    KeyBlock,
    KeyService,
    Movement,
    Reservation,
    ServiceEvent,
} from '../types/domain';

export type RequestJson = (
    path: string,
    options?: {
        method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
        body?: unknown;
        signal?: AbortSignal;
    },
) => Promise<unknown>;

// Statuses the current screens know how to present. Pending requests,
// rejections and expirations are available in /api/v1/reservations.
const presentable: Reservation['status'][] = [
    'approved',
    'checked_out',
    'returned',
    'cancelled',
];

function readSnapshot(value: unknown): DashboardSnapshot {
    const data = (value as { data?: unknown } | null)?.data as
        | (DashboardSnapshot & Record<string, unknown>)
        | undefined;
    if (
        !data ||
        typeof data.referenceDate !== 'string' ||
        typeof data.currentUser?.id !== 'number' ||
        !Array.isArray(data.keys) ||
        !Array.isArray(data.spaces) ||
        !Array.isArray(data.reservations) ||
        !Array.isArray(data.movements) ||
        !Array.isArray(data.team)
    )
        throw new Error('O servidor não retornou o painel esperado.');
    return {
        referenceDate: data.referenceDate,
        currentUser: data.currentUser,
        spaces: data.spaces,
        keys: data.keys,
        reservations: data.reservations.filter((item) =>
            presentable.includes(item.status),
        ),
        movements: data.movements as Movement[],
        team: data.team,
        globalRules: data.globalRules,
        pendingChange: null,
    };
}

function messageOf(value: unknown, fallback: string): string {
    const message = (value as { message?: unknown } | null)?.message;
    return typeof message === 'string' && message ? message : fallback;
}

function blockBody(block: KeyBlock | null) {
    return block
        ? {
              kind: block.kind,
              reason: block.reason,
              starts_at: block.startsAt,
              ends_at: block.endsAt,
          }
        : null;
}

/**
 * KeyService backed by the Laravel API. Every change is authorized and
 * validated by the server; the panel reloads the snapshot afterwards so the
 * view always reflects persisted data. There is no delayed undo: dialogs
 * confirm before sending.
 */
export function createHttpKeyService(request: RequestJson): KeyService {
    const listeners = new Set<(event: ServiceEvent) => void>();
    let last: DashboardSnapshot | null = null;
    let disposed = false;

    async function load(signal?: AbortSignal): Promise<DashboardSnapshot> {
        last = readSnapshot(await request('api/v1/dashboard', { signal }));
        return last;
    }

    async function commit(
        send: () => Promise<unknown>,
        fallback: string,
        signal?: AbortSignal,
    ): Promise<DashboardSnapshot> {
        const response = await send();
        const snapshot = await load(signal);
        if (!disposed)
            listeners.forEach((listener) =>
                listener({ snapshot, message: messageOf(response, fallback) }),
            );
        return snapshot;
    }

    async function teamAccess(
        action: AdminAction & { type: 'team-access' },
    ): Promise<unknown> {
        const member = (last ?? (await load())).team.find(
            (item) => item.id === action.userId,
        );
        const path = `api/v1/users/${action.userId}`;
        if (action.role === 'unauthorized' || action.status === 'revoked')
            return request(`${path}/access`, {
                method: 'PATCH',
                body: { status: 'revoked' },
            });
        let response: unknown = null;
        if (!member || member.role !== action.role)
            response = await request(`${path}/role`, {
                method: 'PATCH',
                body: { role: action.role },
            });
        if (
            !member ||
            member.status !== action.status ||
            member.suspendedUntil !== action.suspendedUntil
        )
            response = await request(`${path}/access`, {
                method: 'PATCH',
                body: {
                    status: action.status,
                    suspended_until:
                        action.status === 'suspended'
                            ? action.suspendedUntil
                            : null,
                },
            });
        return response;
    }

    const service: KeyService = {
        load,
        reserve(value, signal) {
            return commit(
                () =>
                    request('api/v1/reservations', {
                        method: 'POST',
                        signal,
                        body: {
                            key_id: value.keyId,
                            mode: value.mode,
                            starts_at:
                                value.mode === 'now' ? null : value.startsAt,
                            ends_at: value.endsAt,
                            purpose: value.purpose,
                            notes: value.notes,
                        },
                    }),
                'Reserva registrada.',
                signal,
            );
        },
        checkoutReservation(id, signal) {
            return commit(
                () =>
                    request(`api/v1/reservations/${id}/checkout`, {
                        method: 'POST',
                        signal,
                    }),
                'Retirada registrada.',
                signal,
            );
        },
        returnKey(value, signal) {
            return commit(
                () =>
                    request(
                        `api/v1/reservations/${value.reservationId}/return`,
                        {
                            method: 'POST',
                            signal,
                            body: { notes: value.notes },
                        },
                    ),
                'Devolução registrada.',
                signal,
            );
        },
        async registerMovement(keyId, kind, signal) {
            if (kind === 'withdrawal') {
                const end = new Date(
                    Date.parse(`${(last ?? (await load(signal))).referenceDate}Z`) +
                        3_600_000,
                )
                    .toISOString()
                    .slice(0, 19);
                return service.reserve(
                    {
                        keyId,
                        mode: 'now',
                        endsAt: end,
                        purpose: 'Atendimento',
                        notes: '',
                    },
                    signal,
                );
            }
            const open = (await load(signal)).reservations.find(
                (item) => item.keyId === keyId && item.status === 'checked_out',
            );
            if (!open)
                throw new Error('Esta chave não tem uma retirada em aberto.');
            return service.returnKey(
                { reservationId: open.id, notes: '' },
                signal,
            );
        },
        cancelReservation(id) {
            return commit(
                () =>
                    request(`api/v1/reservations/${id}/cancel`, {
                        method: 'POST',
                    }),
                'Reserva cancelada.',
            );
        },
        stageAdmin(action) {
            switch (action.type) {
                case 'save-key': {
                    const draft = action.value;
                    return commit(
                        () =>
                            request(
                                action.keyId === undefined
                                    ? 'api/v1/keys'
                                    : `api/v1/keys/${action.keyId}`,
                                {
                                    method:
                                        action.keyId === undefined
                                            ? 'POST'
                                            : 'PATCH',
                                    body: {
                                        code: draft.code,
                                        name: draft.name,
                                        description: draft.description,
                                        space_id: draft.newSpace
                                            ? null
                                            : draft.spaceId,
                                        new_space: draft.newSpace ?? null,
                                        rules: draft.rules,
                                        block: blockBody(draft.block),
                                    },
                                },
                            ),
                        action.keyId === undefined
                            ? 'Chave cadastrada.'
                            : 'Chave atualizada.',
                    );
                }
                case 'archive-key':
                    return commit(
                        () =>
                            request(`api/v1/keys/${action.keyId}/archive`, {
                                method: 'POST',
                            }),
                        'Chave arquivada.',
                    );
                case 'set-key-block':
                    return commit(
                        () =>
                            request(`api/v1/keys/${action.keyId}/block`, {
                                method: 'PUT',
                                body: { block: blockBody(action.block) },
                            }),
                        action.block ? 'Chave bloqueada.' : 'Chave desbloqueada.',
                    );
                case 'team-access':
                    return commit(
                        () => teamAccess(action),
                        'Acesso da pessoa atualizado.',
                    );
                case 'global-rules':
                    return commit(
                        () =>
                            request('api/v1/settings/access-rules', {
                                method: 'PUT',
                                body: { rules: action.rules },
                            }),
                        'Regras globais atualizadas.',
                    );
            }
        },
        async undoPending() {
            throw new Error(
                'As alterações são confirmadas antes de salvar e não podem ser desfeitas por aqui.',
            );
        },
        subscribe(listener) {
            listeners.add(listener);
            return () => listeners.delete(listener);
        },
        dispose() {
            disposed = true;
            listeners.clear();
        },
    };
    return service;
}
