<?php
require_once '../config/config.php';

ss_require_parent_login();
ensure_kids_tables();
seed_kids_demo_data_if_empty();

if (ss_is_kids_mode()) {
    redirect('kids_index.php');
}

$parent_user_id = (int)get_user_id();
$db = Database::getInstance();
$conn = $db->getConnection();

// If the parent already authenticated for Kids Section in this session, allow quick re-entry.
if (function_exists('ss_kids_can_quick_enter') && ss_kids_can_quick_enter()) {
    $kids_account_id = (int)($_SESSION['kids_account_id'] ?? 0);
    if ($kids_account_id > 0) {
        // Ensure account still belongs to this parent.
        $ok = false;
        $chk = $conn->prepare('SELECT kids_account_id FROM kids_accounts WHERE kids_account_id = ? AND parent_user_id = ? LIMIT 1');
        if ($chk) {
            $chk->bind_param('ii', $kids_account_id, $parent_user_id);
            $chk->execute();
            $ok = (bool)$chk->get_result()->fetch_assoc();
            $chk->close();
        }

        if ($ok) {
            $_SESSION['kids_mode'] = true;
            $_SESSION['kids_parent_user_id'] = $parent_user_id;
            $_SESSION['kids_account_id'] = $kids_account_id;

            $cid = (int)($_SESSION['kids_last_child_id'] ?? 0);
            if ($cid <= 0) {
                $cstmt = $conn->prepare('SELECT child_id FROM kids_children WHERE kids_account_id = ? ORDER BY child_id ASC LIMIT 1');
                if ($cstmt) {
                    $cstmt->bind_param('i', $kids_account_id);
                    $cstmt->execute();
                    $cid = (int)($cstmt->get_result()->fetch_assoc()['child_id'] ?? 0);
                    $cstmt->close();
                }
            }
            $_SESSION['kids_child_id'] = $cid;

            redirect('kids_index.php');
        }
    }
}

$has_account = false;
$stmt = $conn->prepare("SELECT kids_account_id FROM kids_accounts WHERE parent_user_id = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param('i', $parent_user_id);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        $has_account = (bool)$res->fetch_assoc();
    }
    $stmt->close();
}

redirect($has_account ? 'kids_login.php' : 'kids_register.php');
