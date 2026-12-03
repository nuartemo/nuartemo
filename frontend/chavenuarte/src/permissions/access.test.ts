import { describe, expect, it } from 'vitest';
import { assignableRoles, can, canManageMember, canView } from './access';
import type { Permission, Role } from '../types/domain';

describe('permissões visuais', () => {
    it.each<[Role, boolean, boolean]>([
        ['admin', true, true],
        ['supervisor', true, false],
        ['bolsista', false, false],
        ['estudante', false, false],
        ['unauthorized', false, false],
    ])(
        '%s respeita os limites administrativos e de supervisão',
        (role, administrative, supervision) => {
            expect(can(role, 'manageTeam')).toBe(administrative);
            expect(can(role, 'manageKeys')).toBe(administrative);
            expect(can(role, 'supervise')).toBe(supervision);
            expect(canView(role, 'team')).toBe(administrative);
        },
    );

    it('nega todas as permissões ao perfil sem autorização', () => {
        const permissions: Permission[] = [
            'overview',
            'keys',
            'movements',
            'operate',
            'manageKeys',
            'manageTeam',
            'supervise',
        ];
        permissions.forEach((permission) =>
            expect(can('unauthorized', permission)).toBe(false),
        );
        expect(can('unknown' as Role, 'operate')).toBe(false);
    });

    it('estudante consulta chaves, mas não opera nem vê histórico', () => {
        expect(canView('estudante', 'keys')).toBe(true);
        expect(can('estudante', 'operate')).toBe(false);
        expect(canView('estudante', 'movements')).toBe(false);
    });

    it('supervisor só gerencia estudantes e bolsistas; administrador gerencia todos', () => {
        const member = (role: Role) =>
            ({ role }) as Parameters<typeof canManageMember>[1];
        expect(canManageMember('supervisor', member('bolsista'))).toBe(true);
        expect(canManageMember('supervisor', member('estudante'))).toBe(true);
        expect(canManageMember('supervisor', member('supervisor'))).toBe(false);
        expect(canManageMember('supervisor', member('admin'))).toBe(false);
        expect(canManageMember('admin', member('supervisor'))).toBe(true);
        expect(assignableRoles('supervisor')).not.toContain('supervisor');
        expect(assignableRoles('bolsista')).toEqual([]);
    });

    it.each<Role>(['supervisor', 'admin', 'bolsista'])(
        '%s pode consultar e simular operações',
        (role) => {
            expect(can(role, 'operate')).toBe(true);
            expect(canView(role, 'keys')).toBe(true);
            expect(canView(role, 'movements')).toBe(true);
        },
    );
});
