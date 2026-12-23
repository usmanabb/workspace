<?php
declare(strict_types=1);

final class UserRoleAssignments
{
    public static function save(PDO $pdo, int $userId, int $actorId, array $requested, ?array $profile = null): bool
    {
        $adminId = (int) $pdo->query("SELECT id FROM roles WHERE role_key='admin' FOR UPDATE")->fetchColumn();
        $query = $pdo->prepare('SELECT id, username, display_name, active, session_version FROM auth_users WHERE id=? FOR UPDATE');
        $query->execute([$userId]);
        $user = $query->fetch();
        if (!$user) {
            throw new DomainException('User not found.');
        }
        if ($profile !== null && $profile['version'] !== (int) $user['session_version']) {
            throw new DomainException('This account changed. Review its current details and try again.');
        }

        $ids = [];
        foreach ($requested as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($id === false) {
                throw new DomainException('Select valid roles.');
            }
            $ids[$id] = $id;
        }
        if (!$ids) {
            throw new DomainException('Select at least one role.');
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $query = $pdo->prepare('SELECT id, role_key FROM roles WHERE active=1 AND id IN ('.$placeholders.') ORDER BY id');
        $query->execute(array_values($ids));
        $next = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        if (count($next) !== count($ids)) {
            throw new DomainException('One or more roles are no longer active.');
        }

        $query = $pdo->prepare('SELECT r.id, r.role_key FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? ORDER BY r.id');
        $query->execute([$userId]);
        $before = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        if (isset($before[$adminId]) && !isset($next[$adminId]) && $user['active']) {
            $query = $pdo->prepare('SELECT 1 FROM user_roles ur JOIN auth_users u ON u.id=ur.user_id WHERE ur.role_id=? AND u.active=1 AND u.id<>? LIMIT 1');
            $query->execute([$adminId,$userId]);
            if (!$query->fetchColumn()) {
                throw new DomainException('At least one active Admin must remain.');
            }
        }

        $rolesChanged = $before !== $next;
        $username = $profile['username'] ?? $user['username'];
        $displayName = $profile['display_name'] ?? $user['display_name'];
        $profileChanged = $username !== $user['username'] || $displayName !== $user['display_name'];
        if (!$rolesChanged && !$profileChanged) {
            return false;
        }

        $query = $pdo->prepare('UPDATE auth_users SET username=?, display_name=?, session_version=session_version+? WHERE id=?');
        $query->execute([$username,$displayName,(int) ($rolesChanged || $username !== $user['username']),$userId]);
        if ($rolesChanged) {
            $remove = $pdo->prepare('DELETE FROM user_roles WHERE user_id=? AND role_id=?');
            foreach (array_diff_key($before,$next) as $id => $key) {
                $remove->execute([$userId,$id]);
            }
            $insert = $pdo->prepare('INSERT INTO user_roles(user_id,role_id,assigned_by,assigned_at) VALUES(?,?,?,NOW())');
            foreach (array_diff_key($next,$before) as $id => $key) {
                $insert->execute([$userId,$id,$actorId]);
            }
            activity($pdo,'user_role',$userId,'Roles assigned',array_values($before),array_values($next));
        }
        if ($profileChanged) {
            activity($pdo,'user',$userId,'Account details updated',
                ['username'=>$user['username'],'display_name'=>$user['display_name']],
                ['username'=>$username,'display_name'=>$displayName]);
        }
        return true;
    }
}
