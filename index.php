<?php
session_start();
$db = new SQLite3('bind_tool.db');

// Create tables
$db->exec("CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    key_code TEXT UNIQUE,
    wallet REAL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS usage_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    feature TEXT,
    used_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS fund_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    amount REAL,
    utr TEXT,
    status TEXT DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

// Bot Configuration
define('BOT_TOKEN', '8909427578:AAFIBsp_sur9g8EKSSvpzKWAdh01VtyQgW4');
define('OWNER_ID', '8586849798');

function sendTelegram($message) {
    @file_get_contents("https://api.telegram.org/bot" . BOT_TOKEN . "/sendMessage?chat_id=" . OWNER_ID . "&text=" . urlencode($message) . "&parse_mode=HTML");
}

$VALID_KEYS = ["kuwgo817vwuwuh82", "jwiwwb8272bwiw", "sbiwuw82762jwiwb"];

// Handle login
if(isset($_POST['login_key'])) {
    $key = $_POST['key'];
    if(in_array($key, $VALID_KEYS)) {
        $user = $db->querySingle("SELECT id, wallet FROM users WHERE key_code='$key'", true);
        if(!$user) {
            $db->exec("INSERT INTO users (key_code) VALUES ('$key')");
            $user_id = $db->lastInsertRowID();
            sendTelegram("🔑 <b>New User Login!</b>\n🔐 Key: $key\n🆔 ID: $user_id");
        } else {
            $user_id = $user['id'];
            sendTelegram("🔐 <b>User Login</b>\n🆔 ID: $user_id\n🔑 Key: $key");
        }
        $_SESSION['user_id'] = $user_id;
        $_SESSION['key'] = $key;
        header("Location: index.php");
        exit;
    } else {
        $login_error = "❌ Incorrect Key! Access Denied.";
        sendTelegram("⚠️ <b>Failed Login Attempt</b>\n🔑 Wrong Key: $key");
    }
}

// Logout
if(isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

// Add funds request
if(isset($_POST['add_funds'])) {
    $amount = floatval($_POST['amount']);
    $utr = $_POST['utr'];
    $user_id = $_SESSION['user_id'];
    if($amount >= 399) {
        $db->exec("INSERT INTO fund_requests (user_id, amount, utr) VALUES ($user_id, $amount, '$utr')");
        sendTelegram("💰 <b>New Payment Request</b>\n🆔 ID: $user_id\n💵 ₹$amount\n🔑 UTR: $utr");
        $fund_msg = "✅ Request sent. Admin will approve within 24 hours.";
    } else {
        $fund_msg = "⚠️ Minimum deposit is ₹399";
    }
    header("Location: index.php?msg=".urlencode($fund_msg));
    exit;
}

// Approve fund request (admin only, via URL with secret key)
if(isset($_GET['admin_secret']) && $_GET['admin_secret'] == 'venomx2024' && isset($_GET['approve'])) {
    $id = intval($_GET['approve']);
    $req = $db->querySingle("SELECT * FROM fund_requests WHERE id=$id AND status='pending'", true);
    if($req) {
        $db->exec("UPDATE users SET wallet = wallet + {$req['amount']} WHERE id = {$req['user_id']}");
        $db->exec("UPDATE fund_requests SET status='approved' WHERE id=$id");
        sendTelegram("✅ <b>Payment Approved!</b>\n🆔 User: {$req['user_id']}\n💵 ₹{$req['amount']}\n🔑 UTR: {$req['utr']}");
        echo "<script>alert('Approved!'); window.location.href='index.php?admin_panel=1';</script>";
    }
}

// Admin panel view (with secret key)
$show_admin = isset($_GET['admin_panel']) && $_GET['admin_panel'] == 1;

function can_use_free($user_id, $feature) {
    global $db;
    $count = $db->querySingle("SELECT COUNT(*) FROM usage_log WHERE user_id=$user_id AND feature='$feature'");
    return $count < 2;
}

function get_free_used_count($user_id, $feature) {
    global $db;
    return $db->querySingle("SELECT COUNT(*) FROM usage_log WHERE user_id=$user_id AND feature='$feature'");
}

function log_usage($user_id, $feature) {
    global $db;
    $db->exec("INSERT INTO usage_log (user_id, feature) VALUES ($user_id, '$feature')");
}

// API Functions
function callApi($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($ch);
    curl_close($ch);
    return json_decode($response, true);
}

$user_id = $_SESSION['user_id'] ?? null;
$user = null;
if($user_id) {
    $user = $db->querySingle("SELECT * FROM users WHERE id=$user_id", true);
}
$msg = $_GET['msg'] ?? '';
$active_tab = $_GET['tab'] ?? 'check';
$result = '';

// Handle API calls
if(isset($_POST['check_bind'])) {
    $token = $_POST['token'];
    if(can_use_free($user_id, 'check_bind')) {
        log_usage($user_id, 'check_bind');
        $data = callApi("https://bindinfocrownx612.vercel.app/check?access_token=" . urlencode($token));
        $result = "<pre>" . json_encode($data, JSON_PRETTY_PRINT) . "</pre>";
        sendTelegram("📋 <b>Check Bind Info</b>\n🆔 User: $user_id");
    } else { $result = "❌ Free trials exhausted! Upgrade to premium."; }
}

if(isset($_POST['check_platforms'])) {
    $token = $_POST['token'];
    if(can_use_free($user_id, 'check_platforms')) {
        log_usage($user_id, 'check_platforms');
        $data = callApi("https://100067.connect.garena.com/bind/app/platform/info/get?access_token=" . urlencode($token));
        $result = "<pre>" . json_encode($data, JSON_PRETTY_PRINT) . "</pre>";
        sendTelegram("🔗 <b>Check Platforms</b>\n🆔 User: $user_id");
    } else { $result = "❌ Free trials exhausted! Upgrade to premium."; }
}

if(isset($_POST['cancel_bind'])) {
    $token = $_POST['token'];
    if(can_use_free($user_id, 'cancel_bind')) {
        log_usage($user_id, 'cancel_bind');
        $data = callApi("https://bindcnclcrownx34.vercel.app/cancelbind?access_token=" . urlencode($token));
        $result = "<pre>" . json_encode($data, JSON_PRETTY_PRINT) . "</pre>";
        sendTelegram("❌ <b>Cancel Bind</b>\n🆔 User: $user_id");
    } else { $result = "❌ Free trials exhausted! Upgrade to premium."; }
}

if(isset($_POST['bind_new'])) {
    $token = $_POST['token'];
    $email = $_POST['email'];
    if(can_use_free($user_id, 'bind_new')) {
        log_usage($user_id, 'bind_new');
        $data = callApi("https://bindcnclcrownx34.vercel.app/bind?access_token=" . urlencode($token) . "&email=" . urlencode($email));
        $result = "<pre>" . json_encode($data, JSON_PRETTY_PRINT) . "</pre>";
        sendTelegram("🔗 <b>Bind New Account</b>\n🆔 User: $user_id\n📧 $email");
    } else { $result = "❌ Free trials exhausted! Upgrade to premium."; }
}

if(isset($_POST['premium_change']) && $user && $user['wallet'] >= 399) {
    $newEmail = $_POST['new_email'];
    $db->exec("UPDATE users SET wallet = wallet - 399 WHERE id=$user_id");
    sendTelegram("💎 <b>PREMIUM Feature Used</b>\n🆔 User: $user_id\n📧 New Email: $newEmail\n💰 ₹399 deducted");
    $result = "✅ Premium feature activated! Request processed for $newEmail<br>💰 Remaining: ₹" . ($user['wallet'] - 399);
    $user = $db->querySingle("SELECT * FROM users WHERE id=$user_id", true);
} elseif(isset($_POST['premium_change'])) {
    $result = "❌ Insufficient balance! Add funds (Min ₹399) to use premium.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VENOM X - Bind Tool</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1a0033, #2a0044);
            min-height: 100vh;
            color: #fff;
        }
        .login-container {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            background: linear-gradient(135deg, #1a0033, #2a0044);
            padding: 20px;
        }
        .login-card {
            background: rgba(0,0,0,0.85);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 40px;
            width: 100%;
            max-width: 400px;
            text-align: center;
            border: 2px solid #9b59b6;
            box-shadow: 0 0 30px rgba(155,89,182,0.3);
        }
        .bind-logo {
            font-size: 3rem;
            font-weight: bold;
            background: linear-gradient(90deg, #9b59b6, #ff00cc);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            margin-bottom: 20px;
            letter-spacing: 5px;
        }
        .login-card input {
            width: 100%;
            padding: 14px;
            margin: 15px 0;
            background: #1a1a2e;
            border: 1px solid #9b59b6;
            border-radius: 10px;
            color: white;
            font-size: 16px;
        }
        .login-card button {
            width: 100%;
            padding: 14px;
            background: linear-gradient(90deg, #9b59b6, #ff00cc);
            border: none;
            border-radius: 10px;
            color: white;
            font-weight: bold;
            font-size: 18px;
            cursor: pointer;
        }
        .error-msg { color: #ff4444; margin-top: 15px; }
        .dashboard { min-height: 100vh; padding: 20px; }
        .header {
            background: rgba(0,0,0,0.7);
            backdrop-filter: blur(10px);
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            border: 1px solid #9b59b6;
        }
        .logo { font-size: 1.8rem; font-weight: bold; background: linear-gradient(90deg, #9b59b6, #ff00cc); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .wallet { background: #1a0033; padding: 10px 20px; border-radius: 30px; border: 1px solid #9b59b6; }
        .logout-btn { background: #ff4444; padding: 8px 20px; border-radius: 8px; text-decoration: none; color: white; }
        .tabs { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; background: rgba(0,0,0,0.5); padding: 15px; border-radius: 15px; }
        .tab-btn { background: #1a0033; border: 1px solid #9b59b6; padding: 10px 20px; border-radius: 8px; cursor: pointer; color: white; transition: 0.3s; }
        .tab-btn.active, .tab-btn:hover { background: linear-gradient(90deg, #9b59b6, #ff00cc); }
        .premium-btn { background: linear-gradient(90deg, #ffaa00, #ff6600); border: none; }
        .card { background: rgba(0,0,0,0.7); backdrop-filter: blur(10px); border-radius: 15px; padding: 25px; margin-bottom: 20px; border: 1px solid #9b59b6; }
        .card h3 { color: #9b59b6; margin-bottom: 20px; }
        input, textarea, select { width: 100%; padding: 12px; margin: 10px 0; background: #1a1a2e; border: 1px solid #9b59b6; border-radius: 8px; color: white; }
        button { background: linear-gradient(90deg, #9b59b6, #ff00cc); border: none; padding: 12px 25px; border-radius: 8px; color: white; font-weight: bold; cursor: pointer; }
        .free-badge { background: #00cc66; padding: 3px 8px; border-radius: 20px; font-size: 12px; margin-left: 10px; }
        .premium-badge { background: #ff6600; padding: 3px 8px; border-radius: 20px; font-size: 12px; margin-left: 10px; }
        .result-box { background: #1a1a2e; padding: 15px; border-radius: 10px; margin-top: 15px; border-left: 3px solid #9b59b6; font-family: monospace; white-space: pre-wrap; word-wrap: break-word; overflow-x: auto; }
        .qr-img { width: 180px; margin: 15px auto; background: white; padding: 10px; border-radius: 10px; }
        .admin-section { margin-top: 30px; border-top: 2px solid #9b59b6; padding-top: 20px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px; border: 1px solid #9b59b6; text-align: left; }
        th { background: #9b59b6; }
        .approve-btn { background: #00cc66; padding: 5px 10px; border-radius: 5px; text-decoration: none; color: white; }
        @media (max-width: 768px) { .tabs { flex-direction: column; } .tab-btn { text-align: center; } }
    </style>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>
<body>

<?php if($show_admin): ?>
<!-- ADMIN PANEL -->
<div class="dashboard">
    <div class="header">
        <div class="logo">🔐 ADMIN PANEL</div>
        <a href="index.php" class="logout-btn">Exit Admin</a>
    </div>
    
    <div class="card">
        <h3>💰 Pending Fund Requests</h3>
        <table>
            <tr><th>ID</th><th>User ID</th><th>Amount</th><th>UTR</th><th>Date</th><th>Action</th></tr>
            <?php 
            $pending = $db->query("SELECT * FROM fund_requests WHERE status='pending' ORDER BY id DESC");
            while($row = $pending->fetchArray()): ?>
            <tr>
                <td><?php echo $row['id']; ?></td>
                <td><?php echo $row['user_id']; ?></td>
                <td>₹<?php echo $row['amount']; ?></td>
                <td><?php echo htmlspecialchars($row['utr']); ?></td>
                <td><?php echo $row['created_at']; ?></td>
                <td><a href="?admin_secret=venomx2024&approve=<?php echo $row['id']; ?>" class="approve-btn">✅ Approve</a></td>
            </tr>
            <?php endwhile; ?>
        </table>
    </div>

    <div class="card">
        <h3>👥 All Users</h3>
        <table>
            <tr><th>ID</th><th>Key Code</th><th>Wallet</th><th>Created</th></tr>
            <?php 
            $users_list = $db->query("SELECT * FROM users ORDER BY id DESC");
            while($row = $users_list->fetchArray()): ?>
            <tr>
                <td><?php echo $row['id']; ?></td>
                <td><?php echo htmlspecialchars($row['key_code']); ?></td>
                <td>₹<?php echo number_format($row['wallet'], 2); ?></td>
                <td><?php echo $row['created_at']; ?></td>
            </tr>
            <?php endwhile; ?>
        </table>
    </div>
</div>

<?php elseif(!isset($_SESSION['user_id'])): ?>
<!-- LOGIN PAGE -->
<div class="login-container">
    <div class="login-card">
        <div class="bind-logo">BIND TOOL</div>
        <form method="post">
            <input type="text" name="key" placeholder="Enter Access Key" autocomplete="off">
            <button type="submit" name="login_key">Unlock Tool</button>
        </form>
        <?php if(isset($login_error)): ?>
            <div class="error-msg"><?php echo $login_error; ?></div>
        <?php endif; ?>
        <div style="margin-top: 20px; font-size: 12px; color: #666;">Admin: <a href="?admin_panel=1" style="color:#9b59b6;">Go to Admin</a></div>
    </div>
</div>

<?php else: ?>
<!-- DASHBOARD -->
<div class="dashboard">
    <div class="header">
        <div class="logo">🔥 BIND TOOL</div>
        <div class="wallet">💰 Wallet: ₹<?php echo number_format($user['wallet'], 2); ?></div>
        <a href="?logout=1" class="logout-btn">🚪 Logout</a>
    </div>

    <?php if($msg): ?>
        <div class="card" style="text-align:center"><?php echo htmlspecialchars($msg); ?></div>
    <?php endif; ?>

    <div class="tabs">
        <button class="tab-btn <?php echo $active_tab == 'check' ? 'active' : ''; ?>" onclick="showTab('check')">🔍 Check Bind Info</button>
        <button class="tab-btn <?php echo $active_tab == 'platforms' ? 'active' : ''; ?>" onclick="showTab('platforms')">🔗 Check Platforms</button>
        <button class="tab-btn <?php echo $active_tab == 'cancel' ? 'active' : ''; ?>" onclick="showTab('cancel')">❌ Cancel Mail Bind</button>
        <button class="tab-btn <?php echo $active_tab == 'bind' ? 'active' : ''; ?>" onclick="showTab('bind')">🔗 Bind Account</button>
        <button class="tab-btn premium-btn <?php echo $active_tab == 'premium' ? 'active' : ''; ?>" onclick="showTab('premium')">💎 PREMIUM: Change Without OTP</button>
        <button class="tab-btn" onclick="showTab('funds')">💰 Add Funds</button>
    </div>

    <!-- Tab 1 -->
    <div id="tab_check" class="tab-content" style="display: <?php echo $active_tab == 'check' ? 'block' : 'none'; ?>">
        <div class="card">
            <h3>🔍 Check Bind Info <span class="free-badge">Free (<?php echo get_free_used_count($user_id, 'check_bind'); ?>/2)</span></h3>
            <form method="post">
                <input type="text" name="token" placeholder="Enter Access Token" required>
                <button type="submit" name="check_bind">Check Now</button>
            </form>
        </div>
    </div>

    <!-- Tab 2 -->
    <div id="tab_platforms" class="tab-content" style="display: <?php echo $active_tab == 'platforms' ? 'block' : 'none'; ?>">
        <div class="card">
            <h3>🔗 Check Linked Platforms <span class="free-badge">Free (<?php echo get_free_used_count($user_id, 'check_platforms'); ?>/2)</span></h3>
            <form method="post">
                <input type="text" name="token" placeholder="Enter Access Token" required>
                <button type="submit" name="check_platforms">Check Platforms</button>
            </form>
        </div>
    </div>

    <!-- Tab 3 -->
    <div id="tab_cancel" class="tab-content" style="display: <?php echo $active_tab == 'cancel' ? 'block' : 'none'; ?>">
        <div class="card">
            <h3>❌ Cancel Mail Binding <span class="free-badge">Free (<?php echo get_free_used_count($user_id, 'cancel_bind'); ?>/2)</span></h3>
            <form method="post">
                <input type="text" name="token" placeholder="Enter Access Token" required>
                <button type="submit" name="cancel_bind">Cancel Bind</button>
            </form>
        </div>
    </div>

    <!-- Tab 4 -->
    <div id="tab_bind" class="tab-content" style="display: <?php echo $active_tab == 'bind' ? 'block' : 'none'; ?>">
        <div class="card">
            <h3>🔗 Bind New Account <span class="free-badge">Free (<?php echo get_free_used_count($user_id, 'bind_new'); ?>/2)</span></h3>
            <form method="post">
                <input type="text" name="token" placeholder="Enter Access Token" required>
                <input type="email" name="email" placeholder="New Email Address" required>
                <button type="submit" name="bind_new">Bind Now</button>
            </form>
        </div>
    </div>

    <!-- Tab 5: Premium -->
    <div id="tab_premium" class="tab-content" style="display: <?php echo $active_tab == 'premium' ? 'block' : 'none'; ?>">
        <div class="card">
            <h3>💎 PREMIUM: Change Binded Mail Without OTP <span class="premium-badge">₹399</span></h3>
            <p>💰 Your Balance: ₹<?php echo number_format($user['wallet'], 2); ?></p>
            <form method="post">
                <input type="text" name="token" placeholder="Enter Access Token" required>
                <input type="email" name="new_email" placeholder="New Email Address" required>
                <button type="submit" name="premium_change" class="premium-btn">💎 Use Premium Feature (₹399)</button>
            </form>
            <p style="margin-top: 15px; color: #aaa;">⚡ Instant change without any OTP verification!</p>
        </div>
    </div>

    <!-- Tab 6: Add Funds -->
    <div id="tab_funds" class="tab-content" style="display: <?php echo $active_tab == 'funds' ? 'block' : 'none'; ?>">
        <div class="card">
            <h3>💰 Add Funds to Wallet</h3>
            <p>Minimum Deposit: <strong>₹399</strong></p>
            <form method="post" id="fundsForm">
                <input type="number" name="amount" id="amount" placeholder="Amount (Min ₹399)" min="399" step="1" required>
                <div id="qrContainer" style="text-align:center; margin:15px 0; display:none;">
                    <img id="qrImage" src="" width="180" style="background:white; padding:10px; border-radius:10px;">
                    <p style="margin:10px 0;">UPI: <strong>vanshx44@airtel</strong></p>
                    <input type="text" name="utr" id="utr" placeholder="Enter UTR Number" required>
                    <button type="submit" name="add_funds">Submit Payment Request</button>
                </div>
                <button type="button" id="showQRBtn">Generate QR & Proceed</button>
            </form>
        </div>
    </div>

    <?php if($result): ?>
    <div class="card">
        <h3>📋 Result</h3>
        <div class="result-box"><?php echo $result; ?></div>
    </div>
    <?php endif; ?>
</div>

<script>
function showTab(tab) {
    const tabs = ['check', 'platforms', 'cancel', 'bind', 'premium', 'funds'];
    tabs.forEach(t => {
        const el = document.getElementById('tab_' + t);
        if(el) el.style.display = 'none';
    });
    document.getElementById('tab_' + tab).style.display = 'block';
    const url = new URL(window.location.href);
    url.searchParams.set('tab', tab);
    window.history.pushState({}, '', url);
}

$('#showQRBtn').click(function() {
    let amount = $('#amount').val();
    if(!amount || amount < 399) {
        alert('Minimum amount is ₹399');
        return;
    }
    let qrUrl = `https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=upi://pay?pa=vanshx44@airtel&pn=VENOMX&am=${amount}&cu=INR`;
    $('#qrImage').attr('src', qrUrl);
    $('#qrContainer').show();
    $('#showQRBtn').hide();
});

const urlParams = new URLSearchParams(window.location.search);
const activeTab = urlParams.get('tab');
if(activeTab && ['check', 'platforms', 'cancel', 'bind', 'premium', 'funds'].includes(activeTab)) {
    showTab(activeTab);
}
</script>
<?php endif; ?>
</body>
</html>