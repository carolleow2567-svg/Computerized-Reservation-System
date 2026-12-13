<?php

require_once __DIR__ . '/../app/helpers/auth.php';

start_secure_session();

$pdo = require __DIR__ . '/../app/config/database.php';

require_admin();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$adminId = (int) $_SESSION['user_id'];
$successMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['csrf_token'] ?? '');

    if ($token === '' || !hash_equals($_SESSION['csrf_token'], $token)) {
        $errorMsg = 'Session validation failed. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        try {
            if ($action === 'update_profile') {
                $fullName = trim((string) ($_POST['full_name'] ?? ''));
                $email = trim((string) ($_POST['email'] ?? ''));
                $phone = trim((string) ($_POST['phone_number'] ?? ''));

                $nameLength = function_exists('mb_strlen')
                    ? mb_strlen($fullName, 'UTF-8')
                    : strlen($fullName);

                if ($nameLength < 3 || $nameLength > 100) {
                    $errorMsg = 'Enter your full name (3-100 characters).';
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errorMsg = 'Please enter a valid email address.';
                } else {
                    $duplicateQuery = $pdo->prepare("
                        SELECT user_id
                        FROM users
                        WHERE email = :email
                          AND user_id <> :user_id
                        LIMIT 1
                    ");
                    $duplicateQuery->execute([
                        'email' => $email,
                        'user_id' => $adminId,
                    ]);

                    if ($duplicateQuery->fetchColumn()) {
                        $errorMsg = 'That email address is already associated with another account.';
                    } else {
                        $updateQuery = $pdo->prepare("
                            UPDATE users
                            SET
                                full_name = :full_name,
                                email = :email,
                                phone_number = :phone
                            WHERE user_id = :user_id
                              AND role = 'admin'
                        ");
                        $updateQuery->execute([
                            'full_name' => $fullName,
                            'email' => $email,
                            'phone' => $phone,
                            'user_id' => $adminId,
                        ]);

                        $_SESSION['full_name'] = $fullName;
                        $_SESSION['email'] = $email;

                        $successMsg = 'Administrator account details updated successfully.';
                    }
                }
            } elseif ($action === 'change_password') {
                $currentPassword = (string) ($_POST['current_password'] ?? '');
                $newPassword = (string) ($_POST['new_password'] ?? '');
                $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

                $hasUppercase = preg_match('/[A-Z]/', $newPassword) === 1;
                $hasLowercase = preg_match('/[a-z]/', $newPassword) === 1;
                $hasNumber = preg_match('/[0-9]/', $newPassword) === 1;
                $hasSpecial = preg_match('/[^A-Za-z0-9]/', $newPassword) === 1;

                if (
                    $currentPassword === ''
                    || $newPassword === ''
                    || $confirmPassword === ''
                ) {
                    $errorMsg = 'All password fields are required.';
                } elseif (
                    strlen($newPassword) < 12
                    || !$hasUppercase
                    || !$hasLowercase
                    || !$hasNumber
                    || !$hasSpecial
                ) {
                    $errorMsg = 'Use at least 12 characters with uppercase, lowercase, a number and a special character.';
                } elseif ($newPassword !== $confirmPassword) {
                    $errorMsg = 'New password and confirmation do not match.';
                } else {
                    $passwordQuery = $pdo->prepare("
                        SELECT password
                        FROM users
                        WHERE user_id = :user_id
                          AND role = 'admin'
                        LIMIT 1
                    ");
                    $passwordQuery->execute(['user_id' => $adminId]);

                    $adminPassword = $passwordQuery->fetchColumn();

                    if (
                        !$adminPassword
                        || !password_verify($currentPassword, $adminPassword)
                    ) {
                        $errorMsg = 'Current password is incorrect.';
                    } else {
                        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

                        $updatePassword = $pdo->prepare("
                            UPDATE users
                            SET password = :password
                            WHERE user_id = :user_id
                              AND role = 'admin'
                        ");
                        $updatePassword->execute([
                            'password' => $newHash,
                            'user_id' => $adminId,
                        ]);

                        session_regenerate_id(true);
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        $successMsg = 'Administrator password updated successfully.';
                    }
                }
            }
        } catch (PDOException $exception) {
            error_log('CRS admin profile update: ' . $exception->getMessage());
            $errorMsg = 'Unable to update your administrator profile right now. Please try again.';
        }
    }
}

try {
    $adminQuery = $pdo->prepare("
        SELECT
            user_id,
            full_name,
            email,
            phone_number,
            role,
            created_at
        FROM users
        WHERE user_id = :user_id
          AND role = 'admin'
        LIMIT 1
    ");
    $adminQuery->execute(['user_id' => $adminId]);

    $adminUser = $adminQuery->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('CRS admin profile load: ' . $exception->getMessage());
    http_response_code(500);
    exit('Unable to load the administrator profile right now.');
}

if (!$adminUser) {
    $_SESSION = [];
    session_destroy();

    header('Location: admin-login.php?error=unauthorized');
    exit;
}

$initials = '';
$nameParts = preg_split('/\s+/', trim($adminUser['full_name']));

foreach (array_slice($nameParts, 0, 2) as $namePart) {
    if ($namePart !== '') {
        $initials .= strtoupper($namePart[0]);
    }
}

if ($initials === '') {
    $initials = 'AD';
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile Studio | CRS</title>
    <link rel="stylesheet" href="assets/css/m7.css">
    <link rel="stylesheet" href="assets/css/m6.css">
    
</head>
<body class="m6-profile">

<?php
$adminActive = 'profile';
$adminCrumb = 'Admin Profile';
require __DIR__ . '/../app/views/partials/admin_start.php';
?>
<div class="m6-content m6-profile">
        <header class="page-header m6-page-header">
            <div>
                <h1>Admin Profile Studio</h1>
                <p>Customize your administrator identity, security credentials, and workspace defaults.</p>
            </div>
        </header>

        <?php if ($successMsg !== ''): ?>
            <div class="alert alert-success"><?= esc($successMsg) ?></div>
        <?php endif; ?>
        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger"><?= esc($errorMsg) ?></div>
        <?php endif; ?>

        <div class="studio-grid">
            <!-- Left Column: Live 3D Interactive Admin ID Card -->
            <div>
                <div class="id-card-stage">
                    <div id="liveIdCard" class="id-card">
                        <div id="previewBanner" class="id-banner pat-glow">
                            <span id="previewCallsign" class="id-callsign-badge">ADM-006</span>
                        </div>
                        <div class="id-body">
                            <div id="previewAvatarRing" class="id-avatar-ring">
                                <div id="previewAvatarSlot"></div>
                                <span id="previewStatusDot" class="status-dot-live"></span>
                            </div>

                            <div class="id-name" id="previewName"><?= esc($adminUser['full_name']) ?></div>
                            <div class="id-title-row">
                                <span class="id-role-pill" id="previewTitle">System Administrator</span>
                                <span class="id-status-pill" id="previewStatusText">ONLINE</span>
                            </div>

                            <div class="id-bio" id="previewBio">
                                Overseeing rail operations, route access, and system telemetry.
                            </div>

                            <div class="id-meta-grid">
                                <div>
                                    <div class="id-meta-label">Email</div>
                                    <div class="id-meta-val" title="<?= esc($adminUser['email']) ?>"><?= esc($adminUser['email']) ?></div>
                                </div>
                                <div>
                                    <div class="id-meta-label">Phone</div>
                                    <div class="id-meta-val"><?= esc($adminUser['phone_number'] ?: 'Not set') ?></div>
                                </div>
                                <div>
                                    <div class="id-meta-label">Clearance</div>
                                    <div class="id-meta-val mono"><?= strtoupper(esc($adminUser['role'])) ?></div>
                                </div>
                                <div>
                                    <div class="id-meta-label">Member Since</div>
                                    <div class="id-meta-val mono"><?= date('M Y', strtotime($adminUser['created_at'])) ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Live Session Security Summary -->
                <div class="panel">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                        <strong style="font-size:13.5px;">Active Session Telemetry</strong>
                        <span class="tag" style="color:var(--accent-text);background:var(--accent-soft);border-color:var(--accent);">VERIFIED</span>
                    </div>
                    <div class="telemetry-box" style="margin-top:0;">
                        <div>
                            <div class="id-meta-label">Session ID</div>
                            <div class="mono" style="font-size:12px;"><?= substr(session_id(), 0, 12) ?>••••</div>
                        </div>
                        <div>
                            <div class="id-meta-label">CSRF Guard</div>
                            <div class="mono" style="font-size:12px;">Active (SHA-256)</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Multi-Tab Customizer Studio -->
            <div>
                <div class="studio-tabs" role="tablist">
                    <button type="button" class="tab-btn active" data-tab="tab-identity">Identity &amp; Avatar</button>
                    <button type="button" class="tab-btn" data-tab="tab-account">Account Details</button>
                    <button type="button" class="tab-btn" data-tab="tab-security">Security &amp; Password</button>
                    <button type="button" class="tab-btn" data-tab="tab-workspace">Workspace Defaults</button>
                </div>

                <!-- Tab 1: Identity & Avatar Customizer -->
                <section id="tab-identity" class="panel tab-pane active">
                    <div class="section-head">
                        <h2>Identity &amp; Badge Customizer</h2>
                        <p>Personalize your avatar emblem, ring color, banner style, title, and live duty status.</p>
                    </div>

                    <div class="field">
                        <label>Avatar Icon Style</label>
                        <div class="picker-grid" id="avatarPicker">
                            <button type="button" class="icon-pick-btn active" data-avatar="user" title="Classic User">
                                <svg viewBox="0 0 100 100">
                                    <circle
                                        cx="50"
                                        cy="27.5"
                                        r="19"
                                        fill="currentColor"
                                    />
                                    <path
                                        d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z"
                                        fill="currentColor"
                                    />
                                </svg>
                            </button>
                            <button type="button" class="icon-pick-btn" data-avatar="shield" title="Security Shield">
                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                >
                                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/>
                                    <path d="m9 12 2 2 4-4"/>
                                </svg>
                            </button>
                            <button type="button" class="icon-pick-btn" data-avatar="train" title="Rail Emblem">
                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                >
                                    <rect x="4" y="3" width="16" height="14" rx="3"/>
                                    <path d="M4 11h16M8 17l-2 4M16 17l-2 4M8 15h.01M16 15h.01"/>
                                </svg>
                            </button>
                            <button type="button" class="icon-pick-btn" data-avatar="terminal" title="Ops Terminal">
                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                >
                                    <polyline points="4 17 10 11 4 5"/>
                                    <line x1="12" y1="19" x2="20" y2="19"/>
                                </svg>
                            </button>
                            <button type="button" class="icon-pick-btn" data-avatar="initials" title="Initials Monogram">
                                <span style="font-family:'Space Grotesk',sans-serif;font-weight:700;font-size:15px;"><?= esc($initials) ?></span>
                            </button>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label>Avatar Ring Accent</label>
                            <div class="picker-grid" id="ringPicker">
                                <button type="button" class="ring-swatch-btn active" data-ring="var(--accent)" style="background:var(--accent);" title="Theme Accent"></button>
                                <button type="button" class="ring-swatch-btn" data-ring="#10b981" style="background:#10b981;" title="Emerald"></button>
                                <button type="button" class="ring-swatch-btn" data-ring="#f59e0b" style="background:#f59e0b;" title="Amber Gold"></button>
                                <button type="button" class="ring-swatch-btn" data-ring="#3b82f6" style="background:#3b82f6;" title="Cobalt"></button>
                                <button type="button" class="ring-swatch-btn" data-ring="#f43f5e" style="background:#f43f5e;" title="Crimson"></button>
                                <button type="button" class="ring-swatch-btn" data-ring="var(--ink)" style="background:var(--ink);" title="Monochrome"></button>
                            </div>
                        </div>

                        <div class="field">
                            <label>Card Banner Pattern</label>
                            <div class="picker-grid" id="bannerPicker">
                                <button type="button" class="chip-btn active" data-banner="pat-glow">Glow</button>
                                <button type="button" class="chip-btn" data-banner="pat-stripes">Stripes</button>
                                <button type="button" class="chip-btn" data-banner="pat-grid">Grid</button>
                                <button type="button" class="chip-btn" data-banner="">Clean</button>
                            </div>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label for="customTitleInput">Display Title</label>
                            <input id="customTitleInput" type="text" maxlength="40" placeholder="System Administrator">
                        </div>

                        <div class="field">
                            <label for="customCallsignInput">Staff Callsign / ID</label>
                            <input id="customCallsignInput" type="text" maxlength="16" placeholder="ADM-006">
                        </div>
                    </div>

                    <div class="field">
                        <label>Live Duty Status</label>
                        <div class="picker-grid" id="statusPicker">
                            <button type="button" class="chip-btn active" data-status-text="ONLINE" data-status-color="#10b981">Online</button>
                            <button type="button" class="chip-btn" data-status-text="ON DUTY" data-status-color="#3b82f6">On Duty</button>
                            <button type="button" class="chip-btn" data-status-text="DISPATCH" data-status-color="#f59e0b">Dispatching</button>
                            <button type="button" class="chip-btn" data-status-text="DND" data-status-color="#f43f5e">Do Not Disturb</button>
                        </div>
                    </div>

                    <div class="field">
                        <label for="customBioInput">Shift Notes / Bio</label>
                        <textarea id="customBioInput" maxlength="180" placeholder="Overseeing rail operations, route access, and system telemetry."></textarea>
                    </div>

                    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
                        <span id="identitySaveHint" class="mono" style="font-size:12px;color:var(--accent-text);">Changes save automatically</span>
                        <button type="button" id="resetIdentityBtn" class="chip-btn">Reset Identity</button>
                    </div>
                </section>

                <!-- Tab 2: Database Account Details -->
                <section id="tab-account" class="panel tab-pane">
                    <div class="section-head">
                        <h2>Account Details (Database)</h2>
                        <p>Update your administrator record stored in the shared `users` table.</p>
                    </div>

                    <form method="POST" action="admin-profile.php">
                        <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="update_profile">

                        <div class="form-grid">
                            <div class="field full">
                                <label for="full_name">Full Name</label>
                                <input id="full_name" type="text" name="full_name" value="<?= esc($adminUser['full_name']) ?>" required>
                            </div>

                            <div class="field">
                                <label for="email">Email Address</label>
                                <input id="email" type="email" name="email" value="<?= esc($adminUser['email']) ?>" required>
                            </div>

                            <div class="field">
                                <label for="phone_number">Phone Number</label>
                                <input id="phone_number" type="text" name="phone_number" value="<?= esc($adminUser['phone_number'] ?? '') ?>" placeholder="012-3456789">
                            </div>
                        </div>

                        <button type="submit" class="btn-save">Save Account Changes</button>
                    </form>
                </section>

                <!-- Tab 3: Security & Password Change -->
                <section id="tab-security" class="panel tab-pane">
                    <div class="section-head">
                        <h2>Security &amp; Password Update</h2>
                        <p>Verify your current password before setting a new hashed credential.</p>
                    </div>

                    <form method="POST" action="admin-profile.php">
                        <input type="hidden" name="csrf_token" value="<?= esc($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="change_password">

                        <div class="field">
                            <label for="current_password">Current Password</label>
                            <input id="current_password" type="password" name="current_password" placeholder="Enter current password" required>
                        </div>

                        <div class="form-grid">
                            <div class="field">
                                <label for="new_password">New Password (min 6 chars)</label>
                                <input id="new_password" type="password" name="new_password" placeholder="Enter new password" minlength="6" required>
                                <div class="strength-track"><div id="pwdStrengthBar" class="strength-bar"></div></div>
                                <div id="pwdStrengthText" class="mono" style="font-size:11px;color:var(--ink-muted);margin-top:4px;">Strength: —</div>
                            </div>

                            <div class="field">
                                <label for="confirm_password">Confirm New Password</label>
                                <input id="confirm_password" type="password" name="confirm_password" placeholder="Re-enter new password" minlength="6" required>
                            </div>
                        </div>

                        <button type="submit" class="btn-save">Update Password</button>
                    </form>
                </section>

                <!-- Tab 4: Workspace Defaults -->
                <section id="tab-workspace" class="panel tab-pane">
                    <div class="section-head"><h2>Workspace Defaults</h2><p>Choose the default number of recent bookings displayed on the dashboard.</p></div>
                    <div class="field"><label>Default Recent Bookings Shown</label><div class="picker-grid" id="defaultRowsPicker">
                        <button type="button" class="chip-btn" data-rows="5">
                            5 rows
                        </button>
                        <button type="button" class="chip-btn" data-rows="10">
                            10 rows
                        </button>
                        <button type="button" class="chip-btn" data-rows="15">
                            15 rows
                        </button>
                    </div></div>
                    <div
                        style="
                            padding-top: 12px;
                            border-top: 1px solid var(--border);
                            display: flex;
                            justify-content: flex-end;
                            align-items: center;
                        "
                    >
                        <button
                            type="button"
                            id="resetAllPrefsBtn"
                            class="chip-btn"
                        >
                            Reset Profile Preferences
                        </button>
                    </div>
                </section>
            </div>
        </div>
    </div>
<?php require __DIR__ . '/../app/views/partials/admin_end.php'; ?>

<script>
    // 1. Studio Tabs
    // 2. Studio Tabs
    const tabBtns = document.querySelectorAll('.tab-btn');
    const tabPanes = document.querySelectorAll('.tab-pane');
    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            tabBtns.forEach(b => b.classList.remove('active'));
            tabPanes.forEach(p => p.classList.remove('active'));
            btn.classList.add('active');
            document.getElementById(btn.getAttribute('data-tab')).classList.add('active');
        });
    });

    // 3. Live 3D Admin ID Card Tilt
    const liveIdCard = document.getElementById('liveIdCard');
    liveIdCard.addEventListener('mousemove', (e) => {
        const rect = liveIdCard.getBoundingClientRect();
        const x = (e.clientX - rect.left) / rect.width - 0.5;
        const y = (e.clientY - rect.top) / rect.height - 0.5;
        liveIdCard.style.transform = `rotateY(${x * 8}deg) rotateX(${-y * 8}deg)`;
    });
    liveIdCard.addEventListener('mouseleave', () => {
        liveIdCard.style.transform = 'rotateY(0deg) rotateX(0deg)';
    });

    // 4. Identity & Avatar Customizer
    const avatarSvgs = {
        user: `
            <svg viewBox="0 0 100 100">
                <circle
                    cx="50"
                    cy="27.5"
                    r="19"
                    fill="var(--ink)"
                />
                <path
                    d="M 32 54 Q 50 66 68 54 C 79 54 90 61 90 74 L 90 83 C 90 92 83 96 73 96 L 27 96 C 17 96 10 92 10 83 L 10 74 C 10 61 21 54 32 54 Z"
                    fill="var(--ink)"
                />
            </svg>
        `,
        shield: `
            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="var(--ink)"
                stroke-width="2"
            >
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/>
                <path d="m9 12 2 2 4-4"/>
            </svg>
        `,
        train: `
            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="var(--ink)"
                stroke-width="2"
            >
                <rect x="4" y="3" width="16" height="14" rx="3"/>
                <path d="M4 11h16M8 17l-2 4M16 17l-2-4M8 15h.01M16 15h.01"/>
            </svg>
        `,
        terminal: `
            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="var(--ink)"
                stroke-width="2"
            >
                <polyline points="4 17 10 11 4 5"/>
                <line x1="12" y1="19" x2="20" y2="19"/>
            </svg>
        `,
        initials: '<span class="id-initials-text"><?= esc($initials) ?></span>'
    };

    const defaultPrefs = {
        avatar: 'user',
        ringColor: 'var(--accent)',
        banner: 'pat-glow',
        title: 'System Administrator',
        callsign: 'ADM-006',
        statusText: 'ONLINE',
        statusColor: '#10b981',
        bio: 'Overseeing rail operations, route access, and system telemetry.'
    };

    let prefs = Object.assign({}, defaultPrefs, JSON.parse(localStorage.getItem('crs_m6_profile_prefs') || '{}'));

    const previewAvatarSlot = document.getElementById('previewAvatarSlot');
    const previewAvatarRing = document.getElementById('previewAvatarRing');
    const previewBanner = document.getElementById('previewBanner');
    const previewTitle = document.getElementById('previewTitle');
    const previewCallsign = document.getElementById('previewCallsign');
    const previewStatusDot = document.getElementById('previewStatusDot');
    const previewStatusText = document.getElementById('previewStatusText');
    const previewBio = document.getElementById('previewBio');
    const sidebarAvatarBox = document.getElementById('sidebarAvatarBox');
    const sidebarCustomRole = document.getElementById('sidebarCustomRole');

    const customTitleInput = document.getElementById('customTitleInput');
    const customCallsignInput = document.getElementById('customCallsignInput');
    const customBioInput = document.getElementById('customBioInput');

    function renderProfilePrefs() {
        previewAvatarSlot.innerHTML = avatarSvgs[prefs.avatar] || avatarSvgs.user;
        previewAvatarRing.style.borderColor = prefs.ringColor;
        if (sidebarAvatarBox) sidebarAvatarBox.style.borderColor = prefs.ringColor;

        previewBanner.className = 'id-banner ' + (prefs.banner || '');
        previewTitle.textContent = prefs.title || 'System Administrator';
        if (sidebarCustomRole) sidebarCustomRole.textContent = prefs.title || '<?= esc($adminUser['email']) ?>';

        previewCallsign.textContent = prefs.callsign || 'ADM-006';
        previewStatusDot.style.background = prefs.statusColor;
        previewStatusText.textContent = prefs.statusText;
        previewBio.textContent = prefs.bio || defaultPrefs.bio;

        customTitleInput.value = prefs.title;
        customCallsignInput.value = prefs.callsign;
        customBioInput.value = prefs.bio;

        document.querySelectorAll('#avatarPicker .icon-pick-btn').forEach(b => b.classList.toggle('active', b.getAttribute('data-avatar') === prefs.avatar));
        document.querySelectorAll('#ringPicker .ring-swatch-btn').forEach(b => b.classList.toggle('active', b.getAttribute('data-ring') === prefs.ringColor));
        document.querySelectorAll('#bannerPicker .chip-btn').forEach(b => b.classList.toggle('active', b.getAttribute('data-banner') === prefs.banner));
        document.querySelectorAll('#statusPicker .chip-btn').forEach(b => b.classList.toggle('active', b.getAttribute('data-status-text') === prefs.statusText));

        localStorage.setItem('crs_m6_profile_prefs', JSON.stringify(prefs));
    }

    document.querySelectorAll('#avatarPicker .icon-pick-btn').forEach(btn => {
        btn.addEventListener('click', () => { prefs.avatar = btn.getAttribute('data-avatar'); renderProfilePrefs(); });
    });
    document.querySelectorAll('#ringPicker .ring-swatch-btn').forEach(btn => {
        btn.addEventListener('click', () => { prefs.ringColor = btn.getAttribute('data-ring'); renderProfilePrefs(); });
    });
    document.querySelectorAll('#bannerPicker .chip-btn').forEach(btn => {
        btn.addEventListener('click', () => { prefs.banner = btn.getAttribute('data-banner'); renderProfilePrefs(); });
    });
    document.querySelectorAll('#statusPicker .chip-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            prefs.statusText = btn.getAttribute('data-status-text');
            prefs.statusColor = btn.getAttribute('data-status-color');
            renderProfilePrefs();
        });
    });

    customTitleInput.addEventListener('input', () => { prefs.title = customTitleInput.value; renderProfilePrefs(); });
    customCallsignInput.addEventListener('input', () => { prefs.callsign = customCallsignInput.value; renderProfilePrefs(); });
    customBioInput.addEventListener('input', () => { prefs.bio = customBioInput.value; renderProfilePrefs(); });

    document.getElementById('resetIdentityBtn').addEventListener('click', () => {
        prefs = Object.assign({}, defaultPrefs);
        renderProfilePrefs();
    });

    renderProfilePrefs();

    // 5. Password Strength Meter
    const newPwdInput = document.getElementById('new_password');
    const pwdBar = document.getElementById('pwdStrengthBar');
    const pwdText = document.getElementById('pwdStrengthText');
    if (newPwdInput) {
        newPwdInput.addEventListener('input', () => {
            const val = newPwdInput.value;
            let score = 0;
            if (val.length >= 6) score++;
            if (val.length >= 10) score++;
            if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
            if (/[0-9]/.test(val) && /[^A-Za-z0-9]/.test(val)) score++;

            const widths = ['0%', '25%', '50%', '75%', '100%'];
            const colors = ['var(--danger)', 'var(--danger)', 'var(--warn)', 'var(--accent)', '#10b981'];
            const labels = ['—', 'Weak', 'Fair', 'Good', 'Strong'];

            pwdBar.style.width = widths[score];
            pwdBar.style.backgroundColor = colors[score];
            pwdText.textContent = 'Strength: ' + labels[score];
        });
    }

    // 6. Workspace Default Rows Preference
    const rowsBtns = document.querySelectorAll('#defaultRowsPicker .chip-btn');
    function applyDefaultRows(n) {
        localStorage.setItem('crs_m6_default_rows', String(n));
        rowsBtns.forEach(b => b.classList.toggle('active', b.getAttribute('data-rows') === String(n)));
    }
    applyDefaultRows(localStorage.getItem('crs_m6_default_rows') || '5');
    rowsBtns.forEach(btn => btn.addEventListener('click', () => applyDefaultRows(btn.getAttribute('data-rows'))));

    document.getElementById('resetAllPrefsBtn').addEventListener('click', () => {
        localStorage.removeItem('crs_m6_profile_prefs');
        localStorage.removeItem('crs_m6_default_rows');
        location.reload();
    });
</script>
</body>
</html>
