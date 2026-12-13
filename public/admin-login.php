<?php
session_start();
$dbError='';$pdo=null;
try{
    require_once __DIR__.'/../app/config/database.php';}
    catch(Throwable $e){
        $dbError='Database connection is unavailable. Check app/config/database.php or initialize the CRS database.';}

    require_once __DIR__.'/../app/helpers/auth.php';

    if(is_admin()){
        header('Location: admin-dashboard.php');
        exit;}

    $error=$dbError;
$successMessage='';
if(empty($_SESSION['csrf_token']))$_SESSION['csrf_token']=bin2hex(random_bytes(32));
if($_SERVER['REQUEST_METHOD']==='POST'){
 $token=(string)($_POST['csrf_token']??'');
 if($token===''||!hash_equals($_SESSION['csrf_token'],$token))$error='Session validation failed. Refresh and try again.';
 else{
  $identity=trim((string)($_POST['email']??''));$password=(string)($_POST['password']??'');$locked=(int)($_SESSION['admin_login_locked_until']??0);
  if($locked>time())$error='Too many failed attempts. Please wait '.($locked-time()).' seconds.';
  elseif($identity===''||$password==='')$error='Enter both email/name and password.';
  elseif(!$pdo instanceof PDO)$error='Database connection unavailable. Check the CRS database configuration.';
  else{
   try{
    $q=$pdo->prepare("SELECT user_id,full_name,email,password,role FROM users WHERE role='admin' AND (email=:email OR full_name=:name OR (:short_admin='admin' AND email='admin@crs.com')) LIMIT 1");
    $q->execute(['email'=>$identity,'name'=>$identity,'short_admin'=>strtolower($identity)]);$user=$q->fetch();
    if($user&&password_verify($password,$user['password'])){
     session_regenerate_id(true);$_SESSION['user_id']=(int)$user['user_id'];$_SESSION['full_name']=$user['full_name'];$_SESSION['email']=$user['email'];$_SESSION['role']=$user['role'];
     unset($_SESSION['admin_login_attempts'],$_SESSION['admin_login_locked_until']);header('Location: admin-dashboard.php');exit;
    }
    $_SESSION['admin_login_attempts']=(int)($_SESSION['admin_login_attempts']??0)+1;
    if($_SESSION['admin_login_attempts']>=5){$_SESSION['admin_login_attempts']=0;$_SESSION['admin_login_locked_until']=time()+60;}
    $error='Invalid administrator email or password.';
   }catch(PDOException $e){error_log('M6 admin login: '.$e->getMessage());$error='CRS database is not ready. Check database setup and try again.';}
  }
 }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrator Sign In | RailMY CRS</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link
        rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap"
    >

    <style>
        :root {
            --teal: #0F766E;
            --teal-hover: #0B5E58;
            --ink: #1B2430;
            --muted: #55616F;
            --line: #D9DFE6;
            --error: #A62A20;
            --error-bg: #FBE3E0;
            --success: #0F6B3F;
            --success-bg: #DCF2E5;
        }

        * {
            box-sizing: border-box;
        }

        body {
            display: grid;
            min-height: 100vh;
            place-items: center;
            margin: 0;
            padding: 24px;
            background:
                linear-gradient(
                    180deg,
                    rgba(22, 31, 44, .70),
                    rgba(22, 31, 44, .84)
                ),
                url('assets/images/train2.jpg') center / cover no-repeat;
            color: var(--ink);
            font-family: 'IBM Plex Sans', system-ui, sans-serif;
        }

        a {
            color: var(--teal);
            text-decoration: none;
        }

        a:hover {
            text-decoration: underline;
        }

        .login-wrap {
            width: min(100%, 440px);
        }

        .login-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 18px;
            color: #fff;
            text-shadow: 0 1px 3px rgba(0, 0, 0, .3);
        }

        .login-mark {
            display: grid;
            place-items: center;
            width: 42px;
            height: 42px;
            border-radius: 9px;
            background: var(--teal);
            color: #fff;
            font-size: 22px;
        }

        .login-card {
            padding: 28px;
            border: 1px solid var(--line);
            border-radius: 10px;
            background: rgba(255, 255, 255, .96);
            box-shadow: 0 14px 40px rgba(16, 24, 40, .28);
            backdrop-filter: blur(8px);
        }

        .login-card h1 {
            margin: 0 0 5px;
            font-size: 24px;
        }

        .login-intro {
            margin: 0 0 18px;
            color: var(--muted);
        }

        .login-message {
            margin-bottom: 16px;
            padding: 11px 13px;
            border-radius: 6px;
            font-weight: 500;
        }

        .login-message.error {
            background: var(--error-bg);
            color: var(--error);
        }

        .login-message.success {
            background: var(--success-bg);
            color: var(--success);
        }

        .login-field {
            margin-bottom: 16px;
        }

        .login-field label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
        }

        .login-field input {
            display: block;
            width: 100%;
            min-height: 44px;
            padding: 0 12px;
            border: 1px solid #8C98A6;
            border-radius: 6px;
            background: #fff;
            font: inherit;
        }

        .login-field input:focus {
            outline: 3px solid #A8DAD5;
            border-color: var(--teal);
        }

        .login-submit {
            width: 100%;
            min-height: 44px;
            padding: 0 18px;
            border: 1px solid var(--teal);
            border-radius: 6px;
            background: var(--teal);
            color: #fff;
            cursor: pointer;
            font: inherit;
            font-weight: 600;
        }

        .login-submit:hover {
            background: var(--teal-hover);
        }

        .demo-creds {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-top: 16px;
            padding: 11px 12px;
            border: 1px solid var(--line);
            border-radius: 6px;
            background: #F5F8FA;
            color: var(--muted);
            font-size: 13px;
        }

        .demo-creds strong {
            color: var(--ink);
        }

        .demo-creds button {
            padding: 4px 8px;
            border: 0;
            background: transparent;
            color: var(--teal);
            cursor: pointer;
            font: inherit;
            font-weight: 600;
        }

        .login-links {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-top: 18px;
            font-size: 13px;
        }

        .login-links a:first-child {
            margin-right: auto;
        }

        @media (max-width: 480px) {
            body {
                padding: 16px;
            }

            .login-card {
                padding: 22px 18px;
            }
        }
    </style>
    <link rel="stylesheet" href="assets/css/railmy-buttons.css?v=20261213-1">
</head>
<body>
    <main class="login-wrap">
        <div class="login-brand">
            <div class="login-mark" aria-hidden="true">🚆</div>
            <div>
                <strong>RailMY CRS</strong>
                <div>Administrator portal</div>
            </div>
        </div>

        <section class="login-card">
            <h1>Administrator Sign In</h1>
            <p class="login-intro">
                Manage trains, schedules, bookings and seat inventory.
            </p>

            <?php if ($successMessage !== ''): ?>
                <div class="login-message success" role="status">
                    <?= esc($successMessage) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="login-message error" role="alert">
                    <?= esc($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="admin-login.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= esc($_SESSION['csrf_token']) ?>"
                >

                <div class="login-field">
                    <label for="email">Administrator email</label>
                    <input
                        id="email"
                        type="email"
                        name="email"
                        placeholder="admin@example.com"
                        autocomplete="username"
                        required
                        autofocus
                    >
                </div>

                <div class="login-field">
                    <label for="password">Password</label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" class="login-submit">
                    Sign in
                </button>
            </form>

            <div class="demo-creds">
                <span>Demo: <strong>admin@crs.com</strong> / <strong>admin123</strong></span>
                <button type="button" id="fillDemoBtn">Fill</button>
            </div>

            <div class="login-links">
                <a href="setup_crs_database.php">Initialize Database</a>
                <a href="login.php">Passenger sign in</a>
            </div>
        </section>
    </main>
    <script>
        const fillDemoBtn = document.getElementById('fillDemoBtn');
        if (fillDemoBtn) {
            fillDemoBtn.addEventListener('click', () => {
                document.getElementById('email').value = 'admin@crs.com';
                document.getElementById('password').value = 'admin123';
            });
        }
    </script>
</body>
</html>
