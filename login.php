<?php
require_once __DIR__ . '/inc_auth.php';
require_once __DIR__ . '/inc_functions.php';

if (currentUser()) {
    redirect('so_do_chuc_nang.php');
}

$error = null;
if (isset($_GET['locked'])) {
    $error = 'Tài khoản của bạn đã bị khóa hoặc thay đổi quyền, vui lòng đăng nhập lại.';
}

if (isset($_GET['doimk'])) {
    $error = 'Mật khẩu của tài khoản vừa được đổi. Vui lòng đăng nhập lại bằng mật khẩu mới.';
}

$storeLogo = getSetting('store_logo', '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $email = strtolower(post('email'));
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Vui lòng nhập email và mật khẩu';
    } elseif (loginLockedUntil($email) > time()) {
        $minutesLeft = (int) ceil((loginLockedUntil($email) - time()) / 60);
        $error = "Đăng nhập sai quá nhiều lần. Vui lòng thử lại sau {$minutesLeft} phút.";
    } else {
        $user = attemptLogin($email, $password);
        if (!$user) {
            $error = loginLockedUntil($email) > time()
                ? 'Đăng nhập sai quá nhiều lần. Vui lòng thử lại sau 15 phút.'
                : 'Email hoặc mật khẩu không đúng';
        } else {
            redirect('so_do_chuc_nang.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Đăng nhập - QLBH-CLOUD</title>
<?php if ($storeLogo): ?><link rel="icon" href="uploads/store/<?= e($storeLogo) ?>"><?php else: ?><link rel="icon" type="image/png" sizes="32x32" href="img/logo-32.png"><?php endif; ?>
<style>
  body { margin: 0; font-family: -apple-system, Segoe UI, Roboto, sans-serif; background: #f8fafc; display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 100vh; padding: 16px; box-sizing: border-box; }
  .box { width: 100%; max-width: 426px; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 32px; box-sizing: border-box; }
  h1 { margin: 0 0 4px; font-size: 20px; }
  p.sub { margin: 0 0 20px; color: #64748b; font-size: 14px; }
  label { display: block; font-size: 13px; font-weight: 500; margin-bottom: 4px; color: #334155; }
  input { width: 100%; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 12px; font-size: 14px; margin-bottom: 16px; box-sizing: border-box; }
  button { width: 100%; background: #2563eb; color: #fff; border: none; border-radius: 6px; padding: 10px; font-size: 14px; font-weight: 600; cursor: pointer; }
  .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 10px 14px; border-radius: 6px; font-size: 14px; margin-bottom: 16px; }
  @media (max-width: 860px) { input:not([type=checkbox]):not([type=radio]), select, textarea { font-size: 16px !important; } }   /* iPhone khong tu phong to khi cham vao o */
</style>
</head>
<body>
  <form class="box" method="post">
    <?php if ($storeLogo): ?><img src="uploads/store/<?= e($storeLogo) ?>" alt="Logo" style="width:56px;height:56px;object-fit:contain;border-radius:10px;margin-bottom:12px;"><?php else: ?><img src="img/logo.png" alt="KT-SOFT" style="width:56px;height:56px;border-radius:10px;margin-bottom:12px;"><?php endif; ?>
    <h1>QLBH-CLOUD</h1>
    <p class="sub">Đăng nhập để tiếp tục</p>
    <?php if ($error): ?>
      <div class="alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <label for="dn-email">Email</label>
    <input type="email" id="dn-email" name="email" autocomplete="username" required value="<?= e($_POST['email'] ?? '') ?>">
    <label for="dn-mk">Mật khẩu</label>
    <input type="password" id="dn-mk" name="password" autocomplete="current-password" required>
    <button type="submit">Đăng nhập</button>
    <a href="forgot_password.php" style="display:block;text-align:center;margin-top:14px;font-size:13px;color:#64748b;">Quên mật khẩu?</a>
  </form>
<?php require_once __DIR__ . '/inc_legal.php'; echo legalFooterHtml('position:static;'); ?>
</body>
</html>
