<?php
declare(strict_types=1);

// Xử lý đăng xuất quản trị viên và quay về trang đăng nhập

require_once __DIR__ . '/../ham_dung_chung/ho_tro.php';

destroy_app_session();
header('Location: dang_nhap.php');
exit;
