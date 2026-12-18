QUIETBOARD V5 — PHP textboard for InfinityFree
==============================================

FEATURES
- Single-page textboard, post IDs, Anonymous gray display name, admin/mod names red
- Sage replies do not bump; newest 30 non-sticky threads retained; sticky threads protected
- Owners and Public Moderators have different permissions
- Owners can manage accounts and IP bans and see IP addresses
- Public Moderators can moderate posts/threads but cannot view IP addresses, access IP ban actions, manage accounts, or toggle the global board lock
- All staff can change their own password and can post during global lock or in locked threads
- Demo reset every 30 minutes, triggered on the next normal page request

UPGRADE FROM V4
1. Back up htdocs files and export the database in phpMyAdmin.
2. Upload/replace index.php, admin.php, upgrade.php, and demo_reset.php in htdocs. Keep config.php unchanged. Do not rerun installer.php.
3. Sign in with your existing admin account.
4. Visit https://YOUR-DOMAIN/upgrade.php once.
5. Migration adds the role column. All existing accounts become Owners, preserving trusted access.
6. When successful, DELETE upgrade.php immediately.
7. Visit admin.php. Existing accounts are Owners after migration, so use the role selector beside the account you already share publicly and change it to Moderator. Or create a new account with role "Public moderator (no IP access)". Only share Moderator credentials with the demo team.

FRESH INSTALL
1. Create a MySQL database in InfinityFree Control Panel.
2. Upload index.php, admin.php, demo_reset.php, installer.php, and .htaccess to htdocs.
3. Visit /installer.php, enter the exact DB host/name/user/password, and create the first Owner account.
4. Delete installer.php after successful installation.

INFINITYFREE SCHEDULING LIMIT
InfinityFree free hosting has disabled cron jobs and blocks external cron-style requests. Therefore QuietBoard uses a request-triggered reset: the next visitor/admin page load after the 30-minute deadline performs the reset. It does not run at an exact wall-clock time while the site is idle. Exact background scheduling requires a host with supported cron/scheduled tasks.

SECURITY
- Keep config.php private; delete installer.php and upgrade.php after their use.
- Existing admin accounts are migrated as Owners. Create a distinct Moderator account for public demo helpers; never share the Owner login.
- The app avoids displaying/querying IP records for Moderator UI and server-side rejects Moderator IP-ban operations. IP values remain in the database for Owner-only ban enforcement and review.
- IP bans can affect people sharing public Wi-Fi/mobile carrier addresses.
- Use HTTPS and strong, unique passwords. Requirements: PHP 8.1+, PDO MySQL, mbstring, MySQL/MariaDB.
