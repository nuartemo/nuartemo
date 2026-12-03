import type { Permission, Role, TeamMember, View } from '../types/domain';
const common: Permission[] = ['overview', 'keys', 'movements', 'operate'];
const managers: Permission[] = [
    ...common,
    'manageKeys',
    'manageTeam',
    'manageSettings',
];
// Hierarquia homologada: estudante < bolsista < supervisor < administrador.
// O backend decide cada requisição; aqui só se orienta a interface.
const permissions: Record<Role, readonly Permission[]> = {
    admin: [...managers, 'supervise'],
    supervisor: managers,
    bolsista: common,
    estudante: ['overview', 'keys'],
    unauthorized: [],
};
export const roleRank: Record<Role, number> = {
    unauthorized: -1,
    estudante: 0,
    bolsista: 1,
    supervisor: 2,
    admin: 3,
};
export const roleLabels: Record<Role, string> = {
    admin: 'Administrador',
    supervisor: 'Supervisor',
    bolsista: 'Bolsista',
    estudante: 'Estudante',
    unauthorized: 'Sem permissão',
};
export function can(role: Role, permission: Permission): boolean {
    return (
        Object.hasOwn(permissions, role) &&
        permissions[role].includes(permission)
    );
}
/** Cargos que a pessoa pode atribuir; "unauthorized" representa desativar. */
export function assignableRoles(actor: Role): Role[] {
    if (actor === 'admin')
        return ['admin', 'supervisor', 'bolsista', 'estudante', 'unauthorized'];
    if (actor === 'supervisor')
        return ['bolsista', 'estudante', 'unauthorized'];
    return [];
}
export function canManageMember(actor: Role, target: TeamMember): boolean {
    return (
        actor === 'admin' ||
        (actor === 'supervisor' &&
            ['estudante', 'bolsista', 'unauthorized'].includes(target.role))
    );
}
export const navigation: {
    view: View;
    label: string;
    mobileLabel?: string;
    permission: Permission;
}[] = [
    { view: 'overview', label: 'Início', permission: 'overview' },
    { view: 'keys', label: 'Chaves', permission: 'keys' },
    { view: 'movements', label: 'Histórico', permission: 'movements' },
    { view: 'team', label: 'Equipe', permission: 'manageTeam' },
    { view: 'settings', label: 'Configurações', permission: 'manageSettings' },
];
export function canView(role: Role, view: View): boolean {
    if (view === 'management')
        return can(role, 'manageTeam') || can(role, 'manageSettings');
    const item = navigation.find((entry) => entry.view === view);
    return item ? can(role, item.permission) : false;
}
