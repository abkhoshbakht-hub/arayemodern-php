<?php
declare(strict_types=1);

namespace Araye;

use PDO;

final class Auth {
    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_CONTENT_MANAGER = 'content_manager';
    public const ROLE_EDITOR = 'editor';

    public static function login(PDO $db, string $username, string $password, string $ip = '', string $userAgent = ''): ?array {
        $stmt = $db->prepare('SELECT * FROM users WHERE username=? AND active=1 LIMIT 1');
        $stmt->execute([strtolower(trim($username))]);
        $user = $stmt->fetch();
        if (!$user || !Security::verifyPassword($password, (string)$user['password_hash'])) return null;
        $sid = Security::randomToken(32); $csrf = Security::randomToken(32);
        $expires = date('Y-m-d H:i:s', time() + 28800);
        $db->prepare('INSERT INTO sessions (id,user_id,csrf,payload,ip,user_agent,expires_at,created_at,last_seen) VALUES (?,?,?,?,?,?,?,NOW(),NOW())')
            ->execute([$sid, $user['id'], $csrf, null, mb_substr($ip,0,45), mb_substr($userAgent,0,500), $expires]);
        $db->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$user['id']]);
        self::audit($db, (int)$user['id'], 'login', 'user', (string)$user['id'], null, $ip);
        return ['session_id'=>$sid,'csrf'=>$csrf,'expires_at'=>$expires,'user'=>self::publicUser($user)];
    }

    public static function session(PDO $db, string $sid): ?array {
        $stmt = $db->prepare('SELECT s.*, u.username,u.name,u.email,u.active FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.id=? LIMIT 1');
        $stmt->execute([$sid]);
        $s = $stmt->fetch();
        if (!$s || !$s['active'] || strtotime((string)$s['expires_at']) < time()) return null;
        $db->prepare('UPDATE sessions SET last_seen=NOW() WHERE id=?')->execute([$sid]);
        return $s;
    }

    public static function logout(PDO $db, string $sid): void { $db->prepare('DELETE FROM sessions WHERE id=?')->execute([$sid]); }

    public static function revokeAll(PDO $db, int $userId): void { $db->prepare('DELETE FROM sessions WHERE user_id=?')->execute([$userId]); }

    public static function can(PDO $db, int $userId, string $permission): bool {
        // super_admin role implies all; otherwise check role_permissions.
        $q = $db->prepare("SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.slug='super_admin' LIMIT 1");
        $q->execute([$userId]); if ($q->fetch()) return true;
        $q = $db->prepare('SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=? AND p.slug=? LIMIT 1');
        $q->execute([$userId, $permission]); return (bool)$q->fetch();
    }

    public static function audit(PDO $db, ?int $userId, string $action, ?string $entity, ?string $entityId, ?array $detail, string $ip = ''): void {
        // Never store secrets in audit detail.
        $safe = $detail; if (is_array($safe)) { unset($safe['password'],$safe['password_hash'],$safe['token'],$safe['secret']); }
        $db->prepare('INSERT INTO audit_log (user_id,action,entity,entity_id,detail_json,ip,created_at) VALUES (?,?,?,?,?,?,NOW())')
            ->execute([$userId,$action,$entity,$entityId,$safe ? json_encode($safe, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : null, mb_substr($ip,0,45)]);
    }

    private static function publicUser(array $u): array { return ['id'=>(int)$u['id'],'username'=>$u['username'],'name'=>$u['name'],'email'=>$u['email'] ?? null]; }
}
