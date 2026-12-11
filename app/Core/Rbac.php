<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Rbac — Role Based Access Control.
 *
 * Les permissions suivent la convention « module.action » (ex. products.create).
 * Le rôle ADMIN dispose de toutes les permissions.
 */
final class Rbac
{
    /** Cache mémoire des permissions par rôle (évite les requêtes répétées). */
    private static ?array $rolePermissions = null;

    /**
     * Vérifie si l'utilisateur courant possède une permission.
     * Le joker « * » est supporté : products.* couvre products.view et products.create.
     */
    public static function can(string $permission): bool
    {
        if (!Auth::check()) {
            return false;
        }

        if (Auth::isAdmin()) {
            return true;
        }

        $user = Auth::user();
        $granted = $user['permissions'] ?? [];

        if (in_array($permission, $granted, true) || in_array('*', $granted, true)) {
            return true;
        }

        // Support des jokers déclarés côté base (ex. « products.* »)
        foreach ($granted as $candidate) {
            if (str_ends_with($candidate, '.*')) {
                $module = substr($candidate, 0, -2);
                if (str_starts_with($permission, $module . '.')) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Vérifie qu'au moins une permission parmi la liste est accordée. */
    public static function canAny(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (self::can($permission)) {
                return true;
            }
        }
        return false;
    }

    public static function require(string $permission): void
    {
        if (!self::can($permission)) {
            Audit::denied($permission, 'require');
            throw new \RuntimeException("Permission refusée : {$permission}");
        }
    }

    public static function hasRole(string $roleCode): bool
    {
        $user = Auth::user();
        return $user !== null && in_array($roleCode, $user['roles'] ?? [], true);
    }

    /** Permissions accordées à un rôle donné. */
    public static function permissionsOfRole(int $roleId): array
    {
        self::loadCache();
        return self::$rolePermissions[$roleId] ?? [];
    }

    /** Arbre complet des permissions, groupées par module (écran d'administration). */
    public static function permissionTree(): array
    {
        $rows = Database::select('SELECT id, code, module, action, description FROM permissions ORDER BY module, action');
        $tree = [];
        foreach ($rows as $row) {
            $tree[$row['module']][] = $row;
        }
        return $tree;
    }

    /** Remplace l'ensemble des permissions d'un rôle. */
    public static function syncRolePermissions(int $roleId, array $permissionCodes): void
    {
        Database::transaction(function () use ($roleId, $permissionCodes): void {
            Database::delete('role_permissions', 'role_id = :id', [':id' => $roleId]);

            if ($permissionCodes === []) {
                return;
            }

            $placeholders = implode(',', array_fill(0, count($permissionCodes), '?'));
            $rows = Database::select(
                "SELECT id FROM permissions WHERE code IN ({$placeholders})",
                array_values($permissionCodes)
            );

            foreach ($rows as $row) {
                Database::insert('role_permissions', [
                    'role_id'       => $roleId,
                    'permission_id' => (int) $row['id'],
                ]);
            }
        });

        self::$rolePermissions = null;
    }

    /** Remplace les rôles d'un utilisateur. */
    public static function syncUserRoles(int $userId, array $roleCodes, ?int $grantedBy = null): void
    {
        Database::transaction(function () use ($userId, $roleCodes, $grantedBy): void {
            Database::delete('user_roles', 'user_id = :id', [':id' => $userId]);

            if ($roleCodes === []) {
                return;
            }

            $placeholders = implode(',', array_fill(0, count($roleCodes), '?'));
            $rows = Database::select(
                "SELECT id, code FROM roles WHERE code IN ({$placeholders})",
                array_values($roleCodes)
            );

            foreach ($rows as $row) {
                Database::insert('user_roles', [
                    'user_id'    => $userId,
                    'role_id'    => (int) $row['id'],
                    'granted_by' => $grantedBy,
                    'granted_at' => gmdate('Y-m-d H:i:s'),
                ]);
            }
        });
    }

    private static function loadCache(): void
    {
        if (self::$rolePermissions !== null) {
            return;
        }

        $rows = Database::select(
            'SELECT rp.role_id, p.code
             FROM role_permissions rp
             JOIN permissions p ON p.id = rp.permission_id'
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['role_id']][] = (string) $row['code'];
        }

        self::$rolePermissions = $map;
    }

    public static function flush(): void
    {
        self::$rolePermissions = null;
    }
}
