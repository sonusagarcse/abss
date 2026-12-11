<?php
// admin/payment_gateway.php - Dedicated Payment Gateway Control (Razorpay & Cashfree)
require_once 'includes/auth.php';

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_gateway_settings'])) {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        $err = "Security token mismatch. Please refresh and try again.";
    } else {
        $active_gw = in_array($_POST['active_payment_gateway'] ?? '', ['razorpay', 'cashfree']) ? $_POST['active_payment_gateway'] : 'razorpay';
        saveSetting('active_payment_gateway', $active_gw);

        if (isset($_POST['settings']) && is_array($_POST['settings'])) {
            foreach ($_POST['settings'] as $key => $val) {
                saveSetting($key, trim((string)$val));
            }
        }

        log_activity('payment_gateway_updated', "Updated Payment Gateway settings (Active Live Gateway: " . strtoupper($active_gw) . ")");
        $msg = "Payment Gateway settings saved! Active live gateway: " . strtoupper($active_gw);
    }
}

$settings = getAllSettings(true);
$active_gw = $settings['active_payment_gateway'] ?? 'razorpay';

$razorpay_key_id = $settings['razorpay_key_id'] ?? '';
$razorpay_key_secret = $settings['razorpay_key_secret'] ?? '';
$razorpay_webhook_secret = $settings['razorpay_webhook_secret'] ?? '';

$cashfree_env = $settings['cashfree_env'] ?? 'sandbox';
$cashfree_app_id = $settings['cashfree_app_id'] ?? '';
$cashfree_secret_key = $settings['cashfree_secret_key'] ?? '';

$proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$cur_host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base_path = (strpos($cur_host, 'localhost') !== false) ? "http://localhost/abss" : "$proto://$cur_host";
$rzp_webhook_url = $base_path . "/api/razorpay-webhook.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Gateway Settings | ABSS Admin</title>
    <?php include 'includes/head_css.php'; ?>
    <style>
        .gw-selector-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin-bottom: 24px; }
        .gw-card { background: #ffffff; border-radius: 22px; padding: 24px; border: 2px solid #e2e8f0; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.03); transition: all 0.2s; }
        .gw-card.is-live { border-color: #16a34a; background: linear-gradient(180deg, #ffffff 0%, #f0fdf4 100%); }
        .live-badge { display: inline-flex; align-items: center; gap: 6px; background: #16a34a; color: #ffffff; padding: 4px 12px; border-radius: 50px; font-size: 0.72rem; font-weight: 800; text-transform: uppercase; }
        .standby-badge { display: inline-flex; align-items: center; gap: 6px; background: #f1f5f9; color: #64748b; padding: 4px 12px; border-radius: 50px; font-size: 0.72rem; font-weight: 800; text-transform: uppercase; }
        .gw-radio-card { display: flex; align-items: center; justify-content: space-between; padding: 18px 22px; border-radius: 18px; border: 2px solid #e2e8f0; background: #ffffff; cursor: pointer; transition: all 0.2s; }
        .gw-radio-card.selected { border-color: #2563eb; background: #eff6ff; box-shadow: 0 6px 20px rgba(37, 99, 235, 0.12); }
        .secret-wrap { position: relative; display: flex; align-items: center; }
        .secret-wrap input { padding-right: 42px; font-family: monospace; letter-spacing: 0.04em; }
        .secret-eye { position: absolute; right: 10px; background: none; border: none; color: #64748b; cursor: pointer; padding: 6px; font-size: 1rem; }
        @media (max-width: 900px) { .gw-selector-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">
        <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 14px;">
            <div>
                <h1 style="margin: 0 0 4px 0;"><i class="fas fa-credit-card" style="color: #2563eb;"></i> Payment Gateway Control</h1>
                <p style="margin: 0; color: #64748b;">Configure Razorpay &amp; Cashfree API keys and select which gateway is live for Parent &amp; PYQ payments.</p>
            </div>
            <a href="settings" class="btn-glass" style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px;">
                <i class="fas fa-sliders-h"></i> Web Settings
            </a>
        </header>

        <?php if ($msg): ?>
            <div style="background:#f0fdf4; border:1px solid #86efac; color:#166534; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700;">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div style="background:#fef2f2; border:1px solid #fca5a5; color:#991b1b; padding:14px 20px; border-radius:14px; margin-bottom:20px; font-weight:700;">
                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($err); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

            <!-- SELECT ACTIVE LIVE GATEWAY -->
            <div class="gw-card" style="margin-bottom: 24px;">
                <h2 style="margin: 0 0 6px 0; font-size: 1.15rem; color: #0f172a;">Select Live Payment Gateway (Active Checkout)</h2>
                <p style="margin: 0 0 18px 0; font-size: 0.86rem; color: #64748b;">Only the selected gateway will be active for online fee payments and paid PYQ downloads.</p>

                <div class="gw-selector-grid" style="margin-bottom: 0;">
                    <label class="gw-radio-card <?php echo $active_gw === 'razorpay' ? 'selected' : ''; ?>" onclick="selectGwCard(this)">
                        <div style="display:flex; align-items:center; gap:14px;">
                            <input type="radio" name="active_payment_gateway" value="razorpay" <?php echo $active_gw === 'razorpay' ? 'checked' : ''; ?> style="width:18px; height:18px; accent-color:#2563eb;">
                            <div>
                                <strong style="display:block; font-size:1.05rem; color:#0f172a;">Razorpay Gateway</strong>
                                <small style="color:#64748b; font-weight:600;">UPI, Cards, NetBanking + Auto-Capture Webhook</small>
                            </div>
                        </div>
                        <?php echo $active_gw === 'razorpay' ? '<span class="live-badge"><i class="fas fa-circle" style="font-size:0.45rem;"></i> Live</span>' : '<span class="standby-badge">Standby</span>'; ?>
                    </label>

                    <label class="gw-radio-card <?php echo $active_gw === 'cashfree' ? 'selected' : ''; ?>" onclick="selectGwCard(this)">
                        <div style="display:flex; align-items:center; gap:14px;">
                            <input type="radio" name="active_payment_gateway" value="cashfree" <?php echo $active_gw === 'cashfree' ? 'checked' : ''; ?> style="width:18px; height:18px; accent-color:#2563eb;">
                            <div>
                                <strong style="display:block; font-size:1.05rem; color:#0f172a;">Cashfree Payments</strong>
                                <small style="color:#64748b; font-weight:600;">Cashfree PG v3 (Sandbox / Production)</small>
                            </div>
                        </div>
                        <?php echo $active_gw === 'cashfree' ? '<span class="live-badge"><i class="fas fa-circle" style="font-size:0.45rem;"></i> Live</span>' : '<span class="standby-badge">Standby</span>'; ?>
                    </label>
                </div>
            </div>

            <!-- GATEWAY CREDENTIALS GRID -->
            <div class="gw-selector-grid">
                <!-- RAZORPAY SETTINGS -->
                <div class="gw-card <?php echo $active_gw === 'razorpay' ? 'is-live' : ''; ?>">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                        <h3 style="margin:0; font-size:1.12rem; color:#0f172a;"><i class="fas fa-bolt" style="color:#2563eb;"></i> Razorpay Configuration</h3>
                        <?php echo $active_gw === 'razorpay' ? '<span class="live-badge">Active Live</span>' : '<span class="standby-badge">Inactive</span>'; ?>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:14px;">
                        <label>Razorpay Key ID</label>
                        <div class="secret-wrap">
                            <input type="password" name="settings[razorpay_key_id]" id="razorpay_key_id" value="<?php echo htmlspecialchars($razorpay_key_id); ?>" placeholder="rzp_test_... or rzp_live_..." autocomplete="off">
                            <button type="button" class="secret-eye" onclick="toggleSecret('razorpay_key_id', this)"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:14px;">
                        <label>Razorpay Key Secret</label>
                        <div class="secret-wrap">
                            <input type="password" name="settings[razorpay_key_secret]" id="razorpay_key_secret" value="<?php echo htmlspecialchars($razorpay_key_secret); ?>" placeholder="Enter Razorpay Secret Key" autocomplete="off">
                            <button type="button" class="secret-eye" onclick="toggleSecret('razorpay_key_secret', this)"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:12px;">
                        <label>Razorpay Webhook Secret</label>
                        <div class="secret-wrap">
                            <input type="password" name="settings[razorpay_webhook_secret]" id="razorpay_webhook_secret" value="<?php echo htmlspecialchars($razorpay_webhook_secret); ?>" placeholder="Enter Webhook Secret" autocomplete="off">
                            <button type="button" class="secret-eye" onclick="toggleSecret('razorpay_webhook_secret', this)"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>

                    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:12px; font-size:0.78rem; color:#475569;">
                        <strong>Webhook URL:</strong> <code style="word-break:break-all; color:#0f172a; font-weight:700;"><?php echo htmlspecialchars($rzp_webhook_url); ?></code>
                    </div>
                </div>

                <!-- CASHFREE SETTINGS -->
                <div class="gw-card <?php echo $active_gw === 'cashfree' ? 'is-live' : ''; ?>">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                        <h3 style="margin:0; font-size:1.12rem; color:#0f172a;"><i class="fas fa-wallet" style="color:#7c3aed;"></i> Cashfree Configuration</h3>
                        <?php echo $active_gw === 'cashfree' ? '<span class="live-badge">Active Live</span>' : '<span class="standby-badge">Inactive</span>'; ?>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:14px;">
                        <label>Environment Mode</label>
                        <select name="settings[cashfree_env]">
                            <option value="sandbox" <?php echo $cashfree_env === 'sandbox' ? 'selected' : ''; ?>>Sandbox (Testing)</option>
                            <option value="production" <?php echo $cashfree_env === 'production' ? 'selected' : ''; ?>>Production (Live Money)</option>
                        </select>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:14px;">
                        <label>Cashfree App ID (Client ID)</label>
                        <div class="secret-wrap">
                            <input type="password" name="settings[cashfree_app_id]" id="cashfree_app_id" value="<?php echo htmlspecialchars($cashfree_app_id); ?>" placeholder="Enter Cashfree App ID" autocomplete="off">
                            <button type="button" class="secret-eye" onclick="toggleSecret('cashfree_app_id', this)"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>

                    <div class="portal-input-group" style="margin-bottom:12px;">
                        <label>Cashfree Secret Key</label>
                        <div class="secret-wrap">
                            <input type="password" name="settings[cashfree_secret_key]" id="cashfree_secret_key" value="<?php echo htmlspecialchars($cashfree_secret_key); ?>" placeholder="Enter Cashfree Secret Key" autocomplete="off">
                            <button type="button" class="secret-eye" onclick="toggleSecret('cashfree_secret_key', this)"><i class="fas fa-eye"></i></button>
                        </div>
                    </div>

                    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:12px; font-size:0.78rem; color:#475569;">
                        <strong>Supported Flows:</strong> Parent Fee Invoices (<code>parent/view_bill</code>) &amp; Paid PYQ Store (<code>pyq/</code>) using Cashfree PG API v2023-08-01.
                    </div>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end;">
                <button type="submit" name="save_gateway_settings" class="btn-portal" style="padding: 14px 28px; font-size: 0.96rem;">
                    <i class="fas fa-save"></i> Save Payment Gateway Settings
                </button>
            </div>
        </form>
    </main>

    <script>
        function toggleSecret(id, btn) {
            var inp = document.getElementById(id);
            if (!inp) return;
            var icon = btn.querySelector('i');
            if (inp.type === 'password') {
                inp.type = 'text';
                if (icon) icon.className = 'fas fa-eye-slash';
            } else {
                inp.type = 'password';
                if (icon) icon.className = 'fas fa-eye';
            }
        }
        function selectGwCard(label) {
            document.querySelectorAll('.gw-radio-card').forEach(c => c.classList.remove('selected'));
            label.classList.add('selected');
        }
    </script>
</body>
</html>
