import type { KeyService, Role } from '../types/domain';
import { createInstitutionalHttp, InstitutionalHttpError } from './http';
import { createHttpKeyService } from './http-service';

export type InstitutionalConnection =
    | { status: 'pending'; suapIdentifier: string | null }
    | { status: 'ready'; service: KeyService; role: Role };

const roles: Role[] = ['admin', 'supervisor', 'bolsista', 'estudante'];

// Identity, role and data always come from the server session (GET /api/v1/me).
// Nothing stored in the browser can grant a role.
export async function connectInstitutionalPanel(signal: AbortSignal): Promise<InstitutionalConnection> {
    signal.throwIfAborted();
    const root = document.getElementById('chavenuarte-v2-root');
    const apiBase = root?.dataset.apiBase?.trim();
    if (!apiBase) {
        const identifier = root?.dataset.suapIdentifier?.trim();
        return { status: 'pending', suapIdentifier: identifier || null };
    }
    const request = createInstitutionalHttp(new URL(apiBase));
    try {
        const me = await request('api/v1/me', { signal }) as { data?: { role?: unknown; status?: unknown } };
        const role = me.data?.status === 'active' && roles.includes(me.data.role as Role)
            ? me.data.role as Role
            : 'unauthorized';
        return { status: 'ready', service: createHttpKeyService(request), role };
    } catch (error) {
        // Expired session: go through the institutional login again.
        if (error instanceof InstitutionalHttpError && [401, 419].includes(error.status) && root?.dataset.panelUrl)
            window.location.assign(root.dataset.panelUrl);
        throw error;
    }
}
