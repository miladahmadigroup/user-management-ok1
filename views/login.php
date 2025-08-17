<?php
$redirect_url = $redirect_url ?? '/';
$show_register_link = $show_register_link ?? true;
?>

<div class="card">
    <div class="card-header">
        <h5 class="mb-0">ورود به سیستم</h5>
    </div>
    <div class="card-body">
        <form id="loginForm">
            <div class="mb-3">
                <label class="form-label">ایمیل یا موبایل</label>
                <input type="text" name="email" class="form-control" required>
            </div>
            
            <div class="mb-3">
                <label class="form-label">رمز عبور</label>
                <input type="password" name="password" class="form-control" required>
            </div>
            
            <button type="submit" class="btn btn-primary w-100">ورود</button>
        </form>
        
        <?php if ($show_register_link): ?>
        <div class="text-center mt-3">
            <small>حساب کاربری ندارید؟ <a href="#" onclick="showRegisterForm()">ثبت‌نام کنید</a></small>
        </div>
        <?php endif; ?>
        
        <div id="loginResult" class="mt-3"></div>
    </div>
</div>

<script>
document.getElementById('loginForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    const data = Object.fromEntries(formData);
    
    // نمایش loading
    const submitBtn = this.querySelector('button[type="submit"]');
    const originalText = submitBtn.textContent;
    submitBtn.textContent = 'در حال ورود...';
    submitBtn.disabled = true;
    
    callCentralAPI('user-management', 'login', data)
        .then(response => {
            if (response.success) {
                // ذخیره token و اطلاعات کاربر
                localStorage.setItem('central_auth_token', response.data.token);
                localStorage.setItem('central_user_data', JSON.stringify(response.data.user));
                
                showLoginSuccess(response.message);
                
                // اجرای callback اگر وجود داشته باشد
                if (typeof window.onCentralLogin === 'function') {
                    window.onCentralLogin(response.data);
                }
                
                setTimeout(() => {
                    window.location.href = '<?php echo $redirect_url; ?>';
                }, 1000);
            } else {
                showLoginError(response.message);
            }
        })
        .catch(error => {
            showLoginError('خطا در ارتباط با سرور');
        })
        .finally(() => {
            submitBtn.textContent = originalText;
            submitBtn.disabled = false;
        });
});

function showLoginError(message) {
    document.getElementById('loginResult').innerHTML = 
        '<div class="alert alert-danger">' + message + '</div>';
}

function showLoginSuccess(message) {
    document.getElementById('loginResult').innerHTML = 
        '<div class="alert alert-success">' + message + '</div>';
}

function showRegisterForm() {
    // این تابع توسط کلاینت پیاده‌سازی می‌شود
    if (typeof window.showRegisterForm === 'function') {
        window.showRegisterForm();
    } else {
        alert('لطفاً صفحه ثبت‌نام را باز کنید');
    }
}

// تابع بررسی وضعیت لاگین
function isLoggedIn() {
    return localStorage.getItem('central_auth_token') !== null;
}

// تابع دریافت اطلاعات کاربر
function getCurrentUser() {
    const userData = localStorage.getItem('central_user_data');
    return userData ? JSON.parse(userData) : null;
}

// تابع خروج
function logout() {
    localStorage.removeItem('central_auth_token');
    localStorage.removeItem('central_user_data');
    
    if (typeof window.onCentralLogout === 'function') {
        window.onCentralLogout();
    }
    
    window.location.reload();
}

// Export functions for global use
window.isLoggedIn = isLoggedIn;
window.getCurrentUser = getCurrentUser;
window.logout = logout;
</script>