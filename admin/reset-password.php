<?php
declare(strict_types=1);
/**
 * CLI password reset (server/SSH access). Generates a random password,
 * stores only its hash in the DB and writes the plain text to a local file
 * under storage/ (never printed). No default password.
 *
 * Usage: php admin/reset-password.php --username=owner
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require dirname(__DIR__) . '/app/autoload.php';

use Araye\Auth;
use Araye\Database;
use Araye\Security;

$opts = getopt('', ['username:']);
$username = strtolower(trim((string)($opts['username'] ?? '')));
if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,99}$/', $username)) { fwrite(STDERR, "invalid --username\n"); exit(1); }

$db = Database::connect();
$stmt = $db->prepare('SELECT id FROM users WHERE username=? LIMIT 1');
$stmt->execute([$username]);
$id = $stmt->fetchColumn();
if (!$id) { fwrite(STDERR, "user not found\n"); exit(1); }

$password = bin2hex(random_bytes(18));
$db->prepare('UPDATE users SET password_hash=?, updated_at=NOW() WHERE id=?')->execute([Security::hashPassword($password), (int)$id]);
$db->prepare('DELETE FROM sessions WHERE user_id=?')->execute([(int)$id]);

$file = dirname(__DIR__) . '/storage/password-reset-' . $username . '.txt';
file_put_contents($file, "username=$username\npassword=$password\ncreated=" . date('c') . "\nDelete this file after use.\n");

Auth::audit($db, (int)$id, 'password_reset_cli', 'user', (string)$id, null, 'cli');
echo "password reset; new password written to storage/password-reset-$username.txt\n";
