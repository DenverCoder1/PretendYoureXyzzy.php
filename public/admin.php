<?php
declare(strict_types=1);

require dirname(__DIR__) . "/vendor/autoload.php";

use Pyx\Server\ClientIp;
use Pyx\Support\Config;

$config = Config::load(dirname(__DIR__));
$detectedClientIp = ClientIp::fromHeaders(
    (string) ($_SERVER["REMOTE_ADDR"] ?? ""),
    (string) ($_SERVER["HTTP_X_FORWARDED_FOR"] ?? ""),
    $config->list("TRUSTED_PROXIES", "127.0.0.1,::1"),
);

$page = [
    "name" => "admin",
    "active" => "admin",
    "titleKey" => "adminTitle",
    "title" => "Admin · Pretty Horrible People",
];
require dirname(__DIR__) . "/views/components/head.php";
require dirname(__DIR__) . "/views/components/navigation.php";
?>
  <main class="container py-4" id="main">
    <div id="app-error"></div><div id="admin-alert"></div>
    <h1 class="h2 page-heading" data-i18n="administration">Administration</h1><p class="text-body-secondary" data-i18n="adminDescription">Sign in with the server admin password. Every action is checked by the server.</p>
    <section class="app-panel p-4" id="admin-login">
      <h2 class="h4" id="admin-login-title" data-i18n="adminSignIn">Admin sign in</h2>
      <p class="text-body-secondary" data-i18n="adminSignInDescription">Enter the server admin password to view this panel.</p>
      <p class="small text-body-secondary mb-3"><span data-i18n="detectedClientIp">Detected IP address</span>: <code id="admin-client-ip"><?= htmlspecialchars(
          $detectedClientIp ?: "—",
          ENT_QUOTES,
          "UTF-8",
      ) ?></code></p>
      <form class="row g-3" id="admin-login-form" aria-labelledby="admin-login-title">
        <div class="col-sm-8"><label class="form-label" for="admin-password" data-i18n="adminPassword">Admin password</label><input class="form-control" id="admin-password" name="password" type="password" autocomplete="current-password" enterkeyhint="done" required></div>
        <div class="col-sm-4 align-self-end"><button class="btn btn-primary w-100" type="submit" data-realtime-control data-i18n="signIn">Sign in</button></div>
      </form>
    </section>
    <div id="admin-content" hidden>
      <section class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3"><div><h2 class="h4 mb-1" data-i18n="serverStats">Server stats</h2><p class="text-body-secondary mb-0" data-i18n="liveActivity">Live process and multiplayer activity.</p></div><form id="stats-refresh"><button class="btn btn-outline-primary d-inline-flex align-items-center gap-2" type="submit" data-realtime-control><?= getIcon(
            "arrows-rotate",
        ) ?><span data-i18n="refresh">Refresh</span></button></form></div>
        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3" aria-label="Server statistics" data-i18n-aria="serverStatistics">
          <div class="col"><div class="app-panel p-4"><div class="text-body-secondary" data-i18n="users">Users</div><strong class="display-6" data-stat="users">0</strong></div></div>
          <div class="col"><div class="app-panel p-4"><div class="text-body-secondary" data-i18n="games">Games</div><strong class="display-6" data-stat="games">0</strong></div></div>
          <div class="col"><div class="app-panel p-4"><div class="text-body-secondary" data-i18n="uptime">Uptime</div><strong class="display-6" data-stat="uptime">—</strong></div></div>
          <div class="col"><div class="app-panel p-4"><div class="text-body-secondary" data-i18n="memory">Memory</div><strong class="display-6" data-stat="memory">—</strong></div></div>
        </div>
      </section>
      <div class="row g-4">
      <section class="col-lg-7"><div class="app-panel p-4"><h2 class="h4" data-i18n="userServerControls">User and server controls</h2>
        <form id="admin-form" class="row g-3">
          <div class="col-md-6"><label class="form-label" for="admin-action" data-i18n="action">Action</label><select class="form-select" id="admin-action" name="action"><option value="admin:kick" data-i18n="kickUser">Kick user</option><option value="admin:ban" data-i18n="banUser">Ban user</option><option value="admin:whois" data-i18n="userDetails">User details</option><option value="admin:verboseLog" data-i18n="toggleVerboseLogging">Toggle verbose logging</option><option value="admin:reloadCards" data-i18n="reloadCards">Reload cards</option></select></div>
          <div class="col-md-6"><label class="form-label" for="admin-nickname" data-i18n="nickname">Nickname</label><input class="form-control" id="admin-nickname" name="nickname" maxlength="30"></div>
          <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" id="admin-enabled" name="enabled" type="checkbox"><label class="form-check-label" for="admin-enabled" data-i18n="verboseLoggingEnabled">Verbose logging enabled</label></div></div>
          <div class="col-12"><button class="btn btn-primary" type="submit" data-i18n="runAction">Run action</button></div>
        </form>
        <div class="mt-4" id="admin-output" aria-live="polite"></div>
      </div></section>
      <section class="col-lg-5"><div class="app-panel p-4"><h2 class="h4" data-i18n="serverAnnouncement">Server announcement</h2><form id="wall-form"><label class="form-label" for="wall-message" data-i18n="message">Message</label><textarea class="form-control mb-3" id="wall-message" name="message" maxlength="200" rows="4" required></textarea><button class="btn btn-warning" type="submit" data-i18n="broadcastEveryone">Broadcast to everyone</button></form></div></section>
      </div>
    </div>
  </main>
<?php require dirname(__DIR__) . "/views/components/footer.php"; ?>
