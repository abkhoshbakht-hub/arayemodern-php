<?php
declare(strict_types=1);
/**
 * Seed roles/permissions/settings + optional initial admin.
 * No secrets hardcoded. Admin password via ADMIN_PASSWORD env. No committed .env.
 * Usage: ADMIN_USERNAME=owner ADMIN_PASSWORD='...' php database/seed.php
 */
require __DIR__ . '/../app/autoload.php';
$cfg = require __DIR__ . '/../config/config.php';
$db = \Araye\Database::connect($cfg);

// Apply seed.sql
$sql = file_get_contents(__DIR__ . '/seeds/seed.sql');
if ($sql !== false) {
    foreach (array_filter(array_map('trim', preg_split('/;\s*\n/', $sql) ?: [])) as $stmt) {
        $stmt = preg_replace('/^\s*--.*$/m', '', $stmt) ?? $stmt; if (trim($stmt)==='') continue; $db->exec($stmt);
    }
}

// role_permissions: assign all permissions to super_admin; subset to content_manager/editor.
$allPerms = $db->query('SELECT id FROM permissions')->fetchAll(PDO::FETCH_COLUMN);
$super = $db->query("SELECT id FROM roles WHERE slug='super_admin'")->fetchColumn();
$cm = $db->query("SELECT id FROM roles WHERE slug='content_manager'")->fetchColumn();
$ed = $db->query("SELECT id FROM roles WHERE slug='editor'")->fetchColumn();
$ins = $db->prepare('INSERT IGNORE INTO role_permissions (role_id,permission_id) VALUES (?,?)');
foreach ($allPerms as $pid) if ($super) $ins->execute([$super, $pid]);
$cmPerms = ['admin.access','content.read','content.write','content.publish','media.manage','menu.manage','seo.manage','inquiries.view','inquiries.manage'];
$edPerms = ['admin.access','content.read','content.write','media.manage','inquiries.view'];
$sel = $db->prepare('SELECT id FROM permissions WHERE slug=?');
foreach ([$cm=>$cmPerms,$ed=>$edPerms] as $roleId=>$slugs) { if(!$roleId) continue; foreach($slugs as $slug){ $sel->execute([$slug]); $pid=$sel->fetchColumn(); if($pid) $ins->execute([$roleId,$pid]); } }

$username = getenv('ADMIN_USERNAME') ?: null;
$password = getenv('ADMIN_PASSWORD') ?: null;
if ($username && $password) {
    if (strlen($password) < 12) { fwrite(STDERR, "ADMIN_PASSWORD must be >=12 chars\n"); exit(1); }
    $hash = \Araye\Security::hashPassword($password);
    $db->prepare('INSERT IGNORE INTO users (username,name,password_hash,active) VALUES (?,?,?,1)')->execute([strtolower($username), 'Owner', $hash]);
    $selU = $db->prepare('SELECT id FROM users WHERE username=?'); $selU->execute([strtolower($username)]); $uid = $selU->fetchColumn();
    if ($uid && $super) { $db->prepare('INSERT IGNORE INTO user_roles (user_id,role_id) VALUES (?,?)')->execute([$uid,$super]); }
    echo "admin user ensured\n";
}
echo "seed done\n";
