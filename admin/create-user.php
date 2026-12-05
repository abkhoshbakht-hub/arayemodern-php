<?php
declare(strict_types=1);
/**
 * CLI: create the first admin user (or another one) securely.
 * No default account, no hardcoded password, never prints the password.
 *
 * Usage (PowerShell):
 *   $env:ADMIN_PASSWORD='a-long-password'; php admin/create-user.php --username=owner --name="Owner" --email=owner@example.com --role=super_admin
 *
 * Password is read from the ADMIN_PASSWORD environment variable only.
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require dirname(__DIR__) . '/app/autoload.php';

use Araye\Auth;
use Araye\Database;
use Araye\Security;

$opts = getopt('', ['username:', 'name:', 'email:', 'role:']);
$username = strtolower(trim((string)($opts['username'] ?? '')));
$name = trim((string)($opts['name'] ?? ''));
$email = trim((string)($opts['email'] ?? ''));
$role = (string)($opts['role'] ?? 'super_admin');
$password = (string)(getenv('ADMIN_PASSWORD') ?: '');

if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,99}$/', $username)) { fwrite(STDERR, "invalid --username\n"); exit(1); }
if ($name === '' || mb_strlen($name) > 160) { fwrite(STDERR, "invalid --name\n"); exit(1); }
if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) { fwrite(STDERR, "invalid --email\n"); exit(1); }
if (!in_array($role, ['super_admin', 'content_manager', 'editor'], true)) { fwrite(STDERR, "invalid --role\n"); exit(1); }
if (strlen($password) < 12) { fwrite(STDERR, "ADMIN_PASSWORD must be >= 12 chars\n"); exit(1); }

$db = Database::connect();
$chk = $db->prepare('SELECT id FROM users WHERE username=? LIMIT 1');
$chk->execute([$username]);
if ($chk->fetch()) { fwrite(STDERR, "user already exists\n"); exit(1); }
if ($email !== '') {
    $chk = $db->prepare('SELECT id FROM users WHERE email=? LIMIT 1');
    $chk->execute([$email]);
    if ($chk->fetch()) { fwrite(STDERR, "email already exists\n"); exit(1); }
}

$db->beginTransaction();
try {
    $db->prepare('INSERT INTO users (username,name,email,password_hash,active,created_at,updated_at) VALUES (?,?,?,?,1,NOW(),NOW())')
        ->execute([$username, $name, $email !== '' ? $email : null, Security::hashPassword($password)]);
    $id = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug=? LIMIT 1')->execute([$id, $role]);
    Auth::audit($db, $id, 'user_create_cli', 'user', (string)$id, ['username' => $username, 'role' => $role], 'cli');
    $db->commit();
} catch (\Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    fwrite(STDERR, "create failed\n");
    exit(1);
}

echo 'created user #' . $id . ' (' . $username . ') role=' . $role . PHP_EOL;
