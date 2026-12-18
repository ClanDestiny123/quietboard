<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/config.php';
if (empty($_SESSION['admin_id'])) { header('Location: index.php#admin'); exit; }
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function go(): never { header('Location: admin.php'); exit; }
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
} catch (Throwable $e) { http_response_code(500); exit('Database connection failed. Check config.php.'); }
$me = (int)$_SESSION['admin_id'];
$q = $pdo->prepare('SELECT username, role FROM admins WHERE id = ? LIMIT 1'); $q->execute([$me]); $meRow = $q->fetch();
if (!$meRow) { unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']); session_regenerate_id(true); header('Location: index.php#admin'); exit; }
$_SESSION['admin_name'] = (string)$meRow['username']; $_SESSION['admin_role'] = (string)($meRow['role'] ?? 'owner');
$isOwner = $_SESSION['admin_role'] === 'owner';
require_once __DIR__ . '/demo_reset.php';
$demoLastReset = quietboard_demo_reset($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf']) || !hash_equals(token(), (string)$_POST['csrf'])) { http_response_code(403); exit('Invalid request token.'); }
    $action = (string)($_POST['action'] ?? '');
    $ownerOnly = ['create_admin', 'delete_admin', 'change_role', 'set_global_lock', 'unban'];
    if (in_array($action, $ownerOnly, true) && !$isOwner) { http_response_code(403); exit('This control is available only to the board owner.'); }
    if ($action === 'create_admin') {
        $username=trim((string)($_POST['username'] ?? '')); $password=(string)($_POST['password'] ?? ''); $role=(string)($_POST['role'] ?? 'moderator');
        if (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/',$username)) $_SESSION['admin_flash']='Username must be 3–40 characters using letters, numbers, dot, dash, underscore.';
        elseif (strlen($password)<12) $_SESSION['admin_flash']='Use an initial password of at least 12 characters.';
        elseif (!in_array($role,['owner','moderator'],true)) $_SESSION['admin_flash']='Choose a valid role.';
        else { try { $q=$pdo->prepare('INSERT INTO admins (username,password_hash,role) VALUES (?,?,?)'); $q->execute([$username,password_hash($password,PASSWORD_DEFAULT),$role]); $_SESSION['admin_flash']=ucfirst($role).' account created.'; } catch (PDOException $e) { $_SESSION['admin_flash']=$e->getCode()==='23000'?'That username is already in use.':'Could not create the account.'; } }
        go();
    }
    if ($action === 'change_role') {
        $id = (int)($_POST['admin_id'] ?? 0);
        $newRole = (string)($_POST['role'] ?? 'moderator');
        $target = $pdo->prepare('SELECT role FROM admins WHERE id = ? LIMIT 1');
        $target->execute([$id]);
        $oldRole = $target->fetchColumn();
        if ($id === $me) $_SESSION['admin_flash'] = 'You cannot change your own role here.';
        elseif (!$oldRole || !in_array($newRole, ['owner', 'moderator'], true)) $_SESSION['admin_flash'] = 'Invalid account or role.';
        elseif ($oldRole === 'owner' && $newRole === 'moderator' && (int)$pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'owner'")->fetchColumn() <= 1) $_SESSION['admin_flash'] = 'At least one Owner account must remain.';
        else { $pdo->prepare('UPDATE admins SET role = ? WHERE id = ?')->execute([$newRole, $id]); $_SESSION['admin_flash'] = 'Account role updated.'; }
        go();
    }

    if ($action === 'delete_admin') {
        $id=(int)($_POST['admin_id'] ?? 0); $count=(int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
        if ($id===$me) $_SESSION['admin_flash']='You cannot delete the account you are currently using.';
        elseif ($count<=1) $_SESSION['admin_flash']='The last admin account cannot be deleted.';
        else { $pdo->prepare('DELETE FROM admins WHERE id=?')->execute([$id]); $_SESSION['admin_flash']='Account deleted.'; }
        go();
    }
    if ($action === 'change_password') {
        $current=(string)($_POST['current_password'] ?? ''); $new=(string)($_POST['new_password'] ?? ''); $confirm=(string)($_POST['confirm_password'] ?? '');
        $q=$pdo->prepare('SELECT password_hash FROM admins WHERE id=?'); $q->execute([$me]); $hash=$q->fetchColumn();
        if (!$hash || !password_verify($current,(string)$hash)) $_SESSION['admin_flash']='Current password is incorrect.';
        elseif (strlen($new)<12) $_SESSION['admin_flash']='New password must be at least 12 characters.';
        elseif ($new!==$confirm) $_SESSION['admin_flash']='New passwords do not match.';
        else { $pdo->prepare('UPDATE admins SET password_hash=? WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$me]); session_regenerate_id(true); $_SESSION['admin_id']=$me; $_SESSION['admin_name']=(string)$meRow['username']; $_SESSION['admin_role']=(string)$meRow['role']; $_SESSION['admin_flash']='Password changed successfully.'; }
        go();
    }
    if ($action === 'set_global_lock') {
        $value=(isset($_POST['locked']) && (string)$_POST['locked']==='1')?'1':'0';
        $st=$pdo->prepare("INSERT INTO board_settings (setting_key,setting_value) VALUES ('global_lock',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)"); $st->execute([$value]);
        $_SESSION['admin_flash']=$value==='1'?'Global board lock enabled.':'Global board lock disabled.'; go();
    }
    if ($action === 'unban') { $pdo->prepare('DELETE FROM bans WHERE id=?')->execute([(int)($_POST['ban_id'] ?? 0)]); $_SESSION['admin_flash']='IP ban removed.'; go(); }
}
$admins = $isOwner ? $pdo->query('SELECT id,username,role FROM admins ORDER BY id ASC')->fetchAll() : [];
$bans = $isOwner ? $pdo->query('SELECT id,ip_address,reason,created_at FROM bans ORDER BY id DESC')->fetchAll() : [];
$globalLockEnabled = $isOwner && $pdo->query("SELECT setting_value FROM board_settings WHERE setting_key='global_lock' LIMIT 1")->fetchColumn()==='1';
$flash=(string)($_SESSION['admin_flash'] ?? ''); unset($_SESSION['admin_flash']);
$nextReset=$demoLastReset+1800;
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Admin dashboard — <?= h(BOARD_TITLE) ?></title>
<style>
:root{color-scheme:dark;--bg:#111318;--panel:#1b1e25;--line:#343944;--text:#e6e8ed;--muted:#969daa;--link:#9dbcfb;--red:#ff8585}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:15px/1.5 system-ui,sans-serif}main{max-width:850px;margin:auto;padding:20px}a{color:var(--link)}.panel{background:var(--panel);border:1px solid var(--line);border-radius:8px;padding:16px;margin:16px 0}input,select,button{font:inherit;background:#101217;color:var(--text);border:1px solid #454b58;border-radius:5px;padding:9px}input,select{width:100%;display:block;margin:5px 0 12px}button{cursor:pointer;background:#292e39}.row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.muted{color:var(--muted)}.flash{padding:10px;border:1px solid #7a5a2a;border-radius:5px}.danger{color:var(--red)}form.inline{display:inline}.entry{padding:10px 0;border-bottom:1px solid var(--line)}.status-on{color:#ff8585;font-weight:700}.status-off{color:#8ce0a2;font-weight:700}.lock-panel{border-color:#9a4545}.notice{padding:12px;border:1px solid #555;border-radius:7px;background:#20242c}
</style></head><body><main>
<div class="row"><div><h1>Admin dashboard</h1><div class="muted"><?= h(BOARD_TITLE) ?> · <?= h((string)$_SESSION['admin_name']) ?> · <?= h($isOwner?'Owner':'Public moderator') ?></div></div><a href="index.php">← Back to board</a></div>
<?php if ($flash): ?><p class="flash"><?= h($flash) ?></p><?php endif; ?>
<section class="panel"><h2>Automatic demo reset</h2><p>Threads, posts, IP bans, and the global board lock are cleared every 30 minutes. Admin accounts, passwords, roles, and board configuration are preserved.</p><p class="muted">Last reset: <?= gmdate('Y-m-d H:i:s',$demoLastReset) ?> UTC · Next eligible reset: <?= gmdate('Y-m-d H:i:s',$nextReset) ?> UTC.</p><p class="muted">On InfinityFree free hosting, the reset happens on the first page request at or after the deadline, not in the background while the site is idle.</p></section>
<?php if ($isOwner): ?>
<section class="panel lock-panel"><h2>Global board lock</h2><p>Status: <span class="<?= $globalLockEnabled?'status-on':'status-off' ?>"><?= $globalLockEnabled?'LOCKED — visitors are read-only':'OPEN — visitors can post' ?></span></p><p class="muted">Visitors can read while locked. All signed-in staff can continue posting and moderating.</p><form method="post" onsubmit="return confirm('<?= $globalLockEnabled?'Unlock the board?':'Lock public posting?' ?>')"><input type="hidden" name="csrf" value="<?= h(token()) ?>"><input type="hidden" name="action" value="set_global_lock"><input type="hidden" name="locked" value="<?= $globalLockEnabled?'0':'1' ?>"><button><?= $globalLockEnabled?'Unlock entire board':'Lock entire board' ?></button></form></section>
<section class="panel"><h2>Admin accounts</h2><p class="muted">Create a Moderator account for the public demo. Moderators can work with posts and threads, but cannot access IP information, IP bans, account management, or the global lock.</p>
<?php foreach($admins as $a): ?><div class="entry row"><span><?= h((string)$a['username']) ?> <span class="muted">(<?= h((string)$a['role']) ?>)</span> <?= (int)$a['id']===$me?'<strong>(you)</strong>':'' ?></span><?php if((int)$a['id']!==$me): ?><div class="row"><form class="inline" method="post"><input type="hidden" name="csrf" value="<?= h(token()) ?>"><input type="hidden" name="action" value="change_role"><input type="hidden" name="admin_id" value="<?= (int)$a['id'] ?>"><select name="role" aria-label="Role for <?= h((string)$a['username']) ?>"><option value="moderator" <?= $a['role']==='moderator'?'selected':'' ?>>Moderator</option><option value="owner" <?= $a['role']==='owner'?'selected':'' ?>>Owner</option></select><button>Save role</button></form><?php if(count($admins)>1): ?><form class="inline" method="post" onsubmit="return confirm('Delete this account?')"><input type="hidden" name="csrf" value="<?= h(token()) ?>"><input type="hidden" name="action" value="delete_admin"><input type="hidden" name="admin_id" value="<?= (int)$a['id'] ?>"><button>Delete account</button></form><?php endif; ?></div><?php else: ?><span class="muted">Your role cannot be changed here</span><?php endif; ?></div><?php endforeach; ?>
<h3>Create an account</h3><form method="post"><input type="hidden" name="csrf" value="<?= h(token()) ?>"><input type="hidden" name="action" value="create_admin"><label>Username<input name="username" required minlength="3" maxlength="40" pattern="[A-Za-z0-9_.-]+" autocomplete="off"></label><label>Initial password (12+ characters)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label><label>Role<select name="role"><option value="moderator">Public moderator (no IP access)</option><option value="owner">Owner (full access)</option></select></label><button>Create account</button></form></section>
<section class="panel"><h2>IP ban management</h2><p class="muted">Only Owners can view IP addresses and manage IP bans.</p><?php if(!$bans): ?><p class="muted">No IP bans.</p><?php else: foreach($bans as $b): ?><div class="entry row"><div><strong><?= h((string)$b['ip_address']) ?></strong><div class="muted"><?= h((string)$b['reason']) ?> · <?= h((string)$b['created_at']) ?></div></div><form class="inline" method="post"><input type="hidden" name="csrf" value="<?= h(token()) ?>"><input type="hidden" name="action" value="unban"><input type="hidden" name="ban_id" value="<?= (int)$b['id'] ?>"><button>Unban IP</button></form></div><?php endforeach; endif; ?></section>
<?php else: ?><section class="panel notice"><strong>Public moderator permissions</strong><p>You can edit/delete posts, sticky or lock threads, and reply as a moderator. IP addresses and IP-ban controls are hidden and blocked for this role. You cannot manage accounts or the global board lock.</p></section><?php endif; ?>
<section class="panel"><h2>Change your password</h2><form method="post"><input type="hidden" name="csrf" value="<?= h(token()) ?>"><input type="hidden" name="action" value="change_password"><label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><label>New password<input type="password" name="new_password" required minlength="12" autocomplete="new-password"></label><label>Confirm new password<input type="password" name="confirm_password" required minlength="12" autocomplete="new-password"></label><button>Change password</button></form></section>
</main></body></html>
