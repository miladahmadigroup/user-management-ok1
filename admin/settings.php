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

$pageTitle = 'تنظیمات مدیریت کاربران';

// دریافت نقش‌های فعلی
$currentRoles = getSetting('user_roles', 'user,admin,moderator');
$rolesArray = array_filter(array_map('trim', explode(',', $currentRoles)));

// پردازش عملیات
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_role') {
        $newRole = trim($_POST['role_name'] ?? '');
        
        if (empty($newRole)) {
            setFlashMessage('error', 'نام نقش الزامی است');
        } elseif (in_array($newRole, $rolesArray)) {
            setFlashMessage('error', 'این نقش قبلاً وجود دارد');
        } elseif (!preg_match('/^[a-zA-Z_]+$/', $newRole)) {
            setFlashMessage('error', 'نام نقش فقط می‌تواند شامل حروف انگلیسی و _ باشد');
        } else {
            $rolesArray[] = $newRole;
            $newRoles = implode(',', $rolesArray);
            if (setSetting('user_roles', $newRoles)) {
                setFlashMessage('success', 'نقش جدید اضافه شد');
            } else {
                setFlashMessage('error', 'خطا در ذخیره نقش');
            }
        }
        redirect($_SERVER['REQUEST_URI']);
    }
    
    if ($action === 'delete_role') {
        $roleToDelete = $_POST['role_name'] ?? '';
        
        // جلوگیری از حذف نقش‌های پایه
        if (in_array($roleToDelete, ['user', 'admin'])) {
            setFlashMessage('error', 'نمی‌توان نقش‌های پایه را حذف کرد');
        } elseif (in_array($roleToDelete, $rolesArray)) {
            // بررسی استفاده نقش
            try {
                $stmt = $db->prepare("SELECT COUNT(*) FROM um_users WHERE role = ?");
                $stmt->execute([$roleToDelete]);
                $count = $stmt->fetchColumn();
                
                if ($count > 0) {
                    setFlashMessage('error', "این نقش توسط $count کاربر استفاده می‌شود. ابتدا نقش آن‌ها را تغییر دهید");
                } else {
                    $rolesArray = array_filter($rolesArray, function($role) use ($roleToDelete) {
                        return $role !== $roleToDelete;
                    });
                    $newRoles = implode(',', $rolesArray);
                    if (setSetting('user_roles', $newRoles)) {
                        setFlashMessage('success', 'نقش حذف شد');
                    } else {
                        setFlashMessage('error', 'خطا در حذف نقش');
                    }
                }
            } catch (Exception $e) {
                setFlashMessage('error', 'خطا در بررسی استفاده نقش');
            }
        } else {
            setFlashMessage('error', 'نقش یافت نشد');
        }
        redirect($_SERVER['REQUEST_URI']);
    }
    
    if ($action === 'save_settings') {
        $defaultRole = $_POST['default_role'] ?? 'user';
        
        setSetting('user_default_role', $defaultRole);
        
        setFlashMessage('success', 'تنظیمات ذخیره شد');
        redirect($_SERVER['REQUEST_URI']);
    }
}

// دریافت تنظیمات فعلی
$defaultRole = getSetting('user_default_role', 'user');

// آمار نقش‌ها
$roleStats = [];
try {
    foreach ($rolesArray as $role) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM um_users WHERE role = ?");
        $stmt->execute([$role]);
        $roleStats[$role] = $stmt->fetchColumn();
    }
} catch (Exception $e) {
    // نادیده بگیر
}

ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>تنظیمات مدیریت کاربران</h1>
    <a href="users.php" class="btn btn-outline-secondary">
        <i class="fas fa-users me-2"></i>بازگشت به کاربران
    </a>
</div>

<div class="row">
    <!-- نقش‌های کاربری -->
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">نقش‌های کاربری</h5>
            </div>
            <div class="card-body">
                <!-- لیست نقش‌ها -->
                <div class="table-responsive mb-3">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>نقش</th>
                                <th>تعداد کاربر</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rolesArray as $role): ?>
                            <tr>
                                <td>
                                    <span class="badge bg-info"><?php echo htmlspecialchars($role); ?></span>
                                    <?php if (in_array($role, ['user', 'admin'])): ?>
                                        <small class="text-muted">(پایه)</small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $roleStats[$role] ?? 0; ?></td>
                                <td>
                                    <?php if (!in_array($role, ['user', 'admin'])): ?>
                                        <button class="btn btn-outline-danger btn-sm" 
                                                onclick="deleteRole('<?php echo htmlspecialchars($role); ?>')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    <?php else: ?>
                                        <small class="text-muted">غیرقابل حذف</small>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- افزودن نقش جدید -->
                <form method="post" class="border-top pt-3">
                    <input type="hidden" name="action" value="add_role">
                    <div class="row">
                        <div class="col-8">
                            <input type="text" name="role_name" class="form-control" 
                                   placeholder="نام نقش جدید (انگلیسی)" required>
                            <small class="text-muted">فقط حروف انگلیسی و _</small>
                        </div>
                        <div class="col-4">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-plus me-1"></i>افزودن
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- تنظیمات عمومی -->
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">تنظیمات عمومی</h5>
            </div>
            <div class="card-body">
                <form method="post">
                    <input type="hidden" name="action" value="save_settings">
                    
                    <div class="mb-3">
                        <label class="form-label">نقش پیش‌فرض کاربران جدید</label>
                        <select name="default_role" class="form-control">
                            <?php foreach ($rolesArray as $role): ?>
                            <option value="<?php echo htmlspecialchars($role); ?>" 
                                    <?php echo $role === $defaultRole ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($role); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save me-2"></i>ذخیره تنظیمات
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- آمار کلی -->
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">آمار کاربران</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach ($rolesArray as $role): ?>
                    <div class="col-md-3 mb-3">
                        <div class="card border-primary">
                            <div class="card-body text-center">
                                <h3 class="text-primary"><?php echo $roleStats[$role] ?? 0; ?></h3>
                                <p class="mb-0"><?php echo htmlspecialchars($role); ?></p>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- فرم حذف -->
<form id="deleteRoleForm" method="post" style="display:none;">
    <input type="hidden" name="action" value="delete_role">
    <input type="hidden" name="role_name" id="deleteRoleName">
</form>

<script>
function deleteRole(roleName) {
    if (confirm('آیا مطمئن هستید که می‌خواهید نقش "' + roleName + '" را حذف کنید؟')) {
        document.getElementById('deleteRoleName').value = roleName;
        document.getElementById('deleteRoleForm').submit();
    }
}
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../../admin/layout.php';
?>