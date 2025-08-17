<?php
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../core/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

spl_autoload_register(function ($className) {
    $file = __DIR__ . '/../../../core/' . $className . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

try {
    $db = Database::getInstance()->getConnection();
} catch (Exception $e) {
    die('خطا در اتصال به دیتابیس: ' . $e->getMessage());
}

$auth = new Auth();
$auth->requireAdminLogin();

$userId = (int)($_GET['id'] ?? 0);

// بارگذاری کاربر
try {
    $stmt = $db->prepare("
        SELECT u.*, ca.name as client_app_name 
        FROM um_users u 
        LEFT JOIN client_apps ca ON u.client_app_id = ca.id 
        WHERE u.id = ?
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    if (!$user) {
        setFlashMessage('error', 'کاربر یافت نشد');
        redirect('users.php');
    }
} catch (Exception $e) {
    setFlashMessage('error', 'خطا در بارگذاری کاربر');
    redirect('users.php');
}

$pageTitle = 'ویرایش کاربر: ' . $user['name'];

// پردازش فرم
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'user';
    $status = $_POST['status'] ?? 'active';
    
    $errors = [];
    
    // اعتبارسنجی
    if (empty($name)) {
        $errors[] = 'نام الزامی است';
    }
    
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'ایمیل معتبر الزامی است';
    }
    
    if (!empty($mobile) && !preg_match('/^09\d{9}$/', $mobile)) {
        $errors[] = 'شماره موبایل باید 11 رقم و با 09 شروع شود';
    }
    
    if (!empty($password) && strlen($password) < 6) {
        $errors[] = 'رمز عبور باید حداقل 6 کاراکتر باشد';
    }
    
    // بررسی تکراری بودن ایمیل
    if (empty($errors)) {
        try {
            $stmt = $db->prepare("SELECT id FROM um_users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $userId]);
            if ($stmt->fetch()) {
                $errors[] = 'این ایمیل قبلاً ثبت شده است';
            }
        } catch (Exception $e) {
            $errors[] = 'خطا در بررسی ایمیل';
        }
    }
    
    // بررسی تکراری بودن موبایل
    if (!empty($mobile) && empty($errors)) {
        try {
            $stmt = $db->prepare("SELECT id FROM um_users WHERE mobile = ? AND id != ?");
            $stmt->execute([$mobile, $userId]);
            if ($stmt->fetch()) {
                $errors[] = 'این شماره موبایل قبلاً ثبت شده است';
            }
        } catch (Exception $e) {
            $errors[] = 'خطا در بررسی موبایل';
        }
    }
    
    // بروزرسانی کاربر
    if (empty($errors)) {
        try {
            if (!empty($password)) {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE um_users SET name = ?, email = ?, mobile = ?, password = ?, role = ?, status = ? WHERE id = ?");
                $result = $stmt->execute([$name, $email, $mobile ?: null, $hashedPassword, $role, $status, $userId]);
            } else {
                $stmt = $db->prepare("UPDATE um_users SET name = ?, email = ?, mobile = ?, role = ?, status = ? WHERE id = ?");
                $result = $stmt->execute([$name, $email, $mobile ?: null, $role, $status, $userId]);
            }
            
            if ($result) {
                setFlashMessage('success', 'کاربر با موفقیت بروزرسانی شد');
                redirect('users.php');
            } else {
                $errors[] = 'خطا در بروزرسانی کاربر';
            }
        } catch (Exception $e) {
            $errors[] = 'خطا در بروزرسانی: ' . $e->getMessage();
        }
    }
}

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>ویرایش کاربر</h1>
    <a href="users.php" class="btn btn-outline-secondary">
        <i class="fas fa-arrow-right me-2"></i>بازگشت
    </a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?php echo htmlspecialchars($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">ویرایش اطلاعات کاربر</h5>
            </div>
            <div class="card-body">
                <form method="post">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">نام کامل</label>
                            <input type="text" name="name" class="form-control" 
                                   value="<?php echo htmlspecialchars($_POST['name'] ?? $user['name']); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">ایمیل</label>
                            <input type="email" name="email" class="form-control" 
                                   value="<?php echo htmlspecialchars($_POST['email'] ?? $user['email']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">شماره موبایل</label>
                            <input type="text" name="mobile" class="form-control" 
                                   value="<?php echo htmlspecialchars($_POST['mobile'] ?? $user['mobile']); ?>" 
                                   placeholder="09123456789">
                            <small class="text-muted">اختیاری - 11 رقم با 09 شروع شود</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">رمز عبور جدید</label>
                            <input type="password" name="password" class="form-control">
                            <small class="text-muted">خالی بگذارید تا تغییر نکند</small>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">نقش</label>
                            <select name="role" class="form-control">
                                <option value="user" <?php echo ($_POST['role'] ?? $user['role']) === 'user' ? 'selected' : ''; ?>>کاربر عادی</option>
                                <option value="admin" <?php echo ($_POST['role'] ?? $user['role']) === 'admin' ? 'selected' : ''; ?>>مدیر</option>
                                <option value="moderator" <?php echo ($_POST['role'] ?? $user['role']) === 'moderator' ? 'selected' : ''; ?>>ناظر</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">وضعیت</label>
                            <select name="status" class="form-control">
                                <option value="active" <?php echo ($_POST['status'] ?? $user['status']) === 'active' ? 'selected' : ''; ?>>فعال</option>
                                <option value="inactive" <?php echo ($_POST['status'] ?? $user['status']) === 'inactive' ? 'selected' : ''; ?>>غیرفعال</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <div class="alert alert-<?php echo $user['source'] === 'admin' ? 'primary' : 'warning'; ?>">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>منبع ثبت‌نام:</strong> 
                            <?php if ($user['source'] === 'admin'): ?>
                                داشبورد مدیریت
                            <?php else: ?>
                                اپ کلاینت
                                <?php if ($user['client_app_name']): ?>
                                    (<?php echo htmlspecialchars($user['client_app_name']); ?>)
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <small class="text-muted">
                            تاریخ ایجاد: <?php echo date('Y/m/d H:i', strtotime($user['created_at'])); ?>
                            <?php if ($user['updated_at'] !== $user['created_at']): ?>
                                | آخرین بروزرسانی: <?php echo date('Y/m/d H:i', strtotime($user['updated_at'])); ?>
                            <?php endif; ?>
                        </small>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>بروزرسانی
                        </button>
                        <a href="users.php" class="btn btn-secondary">انصراف</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../../admin/layout.php';
?>