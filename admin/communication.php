<?php
// Central authentication + strict admin-only authorization.
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../db.php';
/* ==========================================================
   HELPERS
   ========================================================== */

function comm_normalize_phone($phone) {
    $p = preg_replace('/\D/', '', $phone);
    if (substr($p, 0, 3) === '252') return $p;
    if (substr($p, 0, 1) === '0') return '252' . substr($p, 1);
    return '252' . $p;
}

function comm_apply_placeholders($body, $parent_name, $student_name = '', $amount = '', $balance = '', $score = '', $grade = '') {
    return strtr($body, [
        '{parent_name}'  => $parent_name,
        '{student_name}' => $student_name,
        '{amount}'       => $amount,
        '{balance}'      => $balance,
        '{score}'        => $score,
        '{grade}'        => $grade,
    ]);
}

function comm_render($body, array $vars) {
    return strtr($body, $vars);
}

function comm_send_sms($conn, $phone, $message) {
    $settings = $conn->query("SELECT * FROM sms_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

    if (!$settings || $settings['status'] !== 'enabled') {
        return [false, 'SMS gateway معطل من الإعدادات (Disabled in Settings)'];
    }
    if (empty($settings['api_url']) || empty($settings['api_username']) || empty($settings['api_key'])) {
        return [false, 'إعدادات SMS غير مكتملة (Missing API URL/Username/Key)'];
    }

    $payload = json_encode([
        'mobile'   => comm_normalize_phone($phone),
        'message'  => $message,
        'senderid' => $settings['sender_name'] ?: 'Alkhalil',
        'mType'    => 0,
        'eType'    => 0,
    ]);

    $ch = curl_init($settings['api_url']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($settings['api_username'] . ':' . $settings['api_key']),
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err  = curl_error($ch);
    curl_close($ch);

    if ($curl_err)      return [false, "cURL error: $curl_err"];
    if ($http_code != 200) return [false, "HTTP $http_code — " . substr((string)$response, 0, 300)];

    return [true, substr((string)$response, 0, 500)];
}

function comm_log_message($conn, $parent_id, $recipient_name, $phone, $type, $template_id, $body, $status, $note, $channel = 'both') {
    $conn->prepare("
        INSERT INTO message_history
            (parent_id, recipient_name, phone, message_type, channel, template_id, message_body, sent_by, status, response_note)
        VALUES (?,?,?,?,?,?,?,?,?,?)
    ")->execute([$parent_id, $recipient_name, $phone, $type, $channel, $template_id ?: null, $body, $_SESSION['user_id'], $status, $note]);
}

function comm_dispatch($conn, $parent_id, $recipient_name, $phone, $message, $type, $template_id, $channel) {
    if (!in_array($channel, ['sms', 'in_app', 'both'], true)) {
        $channel = 'both';
    }

    if ($channel === 'in_app') {
        comm_log_message($conn, $parent_id, $recipient_name, $phone, $type, $template_id, $message, 'success', 'إشعار داخل التطبيق فقط (لم يتم إرسال SMS)', $channel);
        return [true, 'in-app only'];
    }

    [$ok, $note] = comm_send_sms($conn, $phone, $message);
    comm_log_message($conn, $parent_id, $recipient_name, $phone, $type, $template_id, $message, $ok ? 'success' : 'failed', $note, $channel);
    return [$ok, $note];
}

/* ==========================================================
   AJAX DISPATCH
   ========================================================== */
if (isset($_GET['action']) || isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_GET['action'] ?? $_POST['action'];

    try {
        switch ($action) {

            case 'search_parents': {
                $q = trim($_GET['q'] ?? '');
                if (strlen($q) < 2) { echo json_encode([]); break; }
                $like = '%' . $q . '%';
                $stmt = $conn->prepare("
                    SELECT DISTINCT p.id, p.parent_code, p.full_name, p.phone,
                        (SELECT GROUP_CONCAT(full_name SEPARATOR ', ') FROM students WHERE parent_id = p.id AND status='active') AS students
                    FROM parents p
                    LEFT JOIN students s ON s.parent_id = p.id
                    WHERE p.full_name LIKE ? OR p.parent_code LIKE ? OR p.phone LIKE ? OR s.full_name LIKE ?
                    ORDER BY p.full_name LIMIT 15
                ");
                $stmt->execute([$like, $like, $like, $like]);
                echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
                break;
            }

            case 'get_all_parents_count': {
                $count = (int) $conn->query("SELECT COUNT(*) FROM parents WHERE status = 'active'")->fetchColumn();
                echo json_encode(['count' => $count]);
                break;
            }

            case 'send_message': {
                $mode        = $_POST['mode'] ?? '';
                $parent_ids  = json_decode($_POST['parent_ids'] ?? '[]', true) ?: [];
                $message     = trim($_POST['message'] ?? '');
                $template_id = intval($_POST['template_id'] ?? 0);
                $log_type    = trim($_POST['log_type'] ?? '') ?: $mode;
                $channel     = trim($_POST['channel'] ?? 'both');
                if (!in_array($channel, ['sms', 'in_app', 'both'], true)) { $channel = 'both'; }

                if (empty($message)) { echo json_encode(['error' => 'الرسالة فارغة.']); break; }

                if (in_array($mode, ['all', 'emergency'])) {
                    $recipients = $conn->query("SELECT id, full_name, phone FROM parents WHERE status = 'active'")->fetchAll(PDO::FETCH_ASSOC);
                } elseif (in_array($mode, ['individual', 'selected']) && !empty($parent_ids)) {
                    $ph = implode(',', array_fill(0, count($parent_ids), '?'));
                    $stmt = $conn->prepare("SELECT id, full_name, phone FROM parents WHERE id IN ($ph)");
                    $stmt->execute($parent_ids);
                    $recipients = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } else {
                    echo json_encode(['error' => 'لم يتم تحديد أي مستلم.']); break;
                }

                $sent = 0; $failed = 0;
                foreach ($recipients as $r) {
                    $personalized = comm_apply_placeholders($message, $r['full_name']);
                    [$ok, $note] = comm_dispatch($conn, $r['id'], $r['full_name'], $r['phone'], $personalized, $log_type, $template_id, $channel);
                    $ok ? $sent++ : $failed++;
                }

                echo json_encode(['total' => count($recipients), 'sent' => $sent, 'failed' => $failed]);
                break;
            }

            case 'get_templates': {
                $stmt = $conn->query("SELECT * FROM message_templates ORDER BY created_at DESC");
                echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
                break;
            }

            case 'save_template': {
                $id   = intval($_POST['id'] ?? 0);
                $type = trim($_POST['template_type'] ?? '');
                $name = trim($_POST['name'] ?? '');
                $body = trim($_POST['body'] ?? '');
                $status = $_POST['status'] ?? 'active';

                if (empty($type) || empty($name) || empty($body)) { echo json_encode(['error' => 'يرجى تعبئة جميع الحقول.']); break; }

                if ($id > 0) {
                    $conn->prepare("UPDATE message_templates SET template_type=?, name=?, body=?, status=? WHERE id=?")
                         ->execute([$type, $name, $body, $status, $id]);
                } else {
                    $conn->prepare("INSERT INTO message_templates (template_type, name, body, status) VALUES (?,?,?,?)")
                         ->execute([$type, $name, $body, $status]);
                }
                echo json_encode(['success' => true]);
                break;
            }

            case 'delete_template': {
                $id = intval($_POST['id'] ?? 0);
                $conn->prepare("DELETE FROM message_templates WHERE id = ?")->execute([$id]);
                echo json_encode(['success' => true]);
                break;
            }

            case 'toggle_template': {
                $id = intval($_POST['id'] ?? 0);
                $status = $_POST['status'] ?? 'active';
                $conn->prepare("UPDATE message_templates SET status = ? WHERE id = ?")->execute([$status, $id]);
                echo json_encode(['success' => true]);
                break;
            }

            case 'get_history': {
                $q    = trim($_GET['q'] ?? '');
                $type = trim($_GET['type'] ?? '');
                $sql  = "SELECT h.*, u.full_name AS sent_by_name, t.name AS template_name
                         FROM message_history h
                         LEFT JOIN users u ON u.id = h.sent_by
                         LEFT JOIN message_templates t ON t.id = h.template_id
                         WHERE 1=1";
                $params = [];
                if ($q !== '') { $sql .= " AND (h.recipient_name LIKE ? OR h.phone LIKE ?)"; $params[] = "%$q%"; $params[] = "%$q%"; }
                if ($type !== '' && $type !== 'any') { $sql .= " AND h.message_type = ?"; $params[] = $type; }
                $sql .= " ORDER BY h.id DESC LIMIT 100";

                $stmt = $conn->prepare($sql);
                $stmt->execute($params);
                echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
                break;
            }

            case 'export_history_csv': {
                $rows = $conn->query("
                    SELECT h.recipient_name, h.phone, h.message_type, t.name AS template_name,
                           h.message_body, u.full_name AS sent_by_name, h.status, h.created_at
                    FROM message_history h
                    LEFT JOIN users u ON u.id = h.sent_by
                    LEFT JOIN message_templates t ON t.id = h.template_id
                    ORDER BY h.id DESC
                ")->fetchAll(PDO::FETCH_ASSOC);

                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="message_history.csv"');
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Recipient', 'Phone', 'Type', 'Template', 'Message', 'Sent By', 'Status', 'Date']);
                foreach ($rows as $r) {
                    fputcsv($out, [$r['recipient_name'], $r['phone'], $r['message_type'], $r['template_name'], $r['message_body'], $r['sent_by_name'], $r['status'], $r['created_at']]);
                }
                fclose($out);
                exit();
            }

            case 'get_settings': {
                $s = $conn->query("SELECT * FROM sms_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
                if ($s && !empty($s['api_key'])) {
                    $s['api_key_masked'] = '••••••' . substr($s['api_key'], -4);
                    unset($s['api_key']);
                }
                echo json_encode($s ?: new stdClass());
                break;
            }

            case 'save_settings': {
                $provider    = trim($_POST['provider'] ?? 'hormuud');
                $api_url     = trim($_POST['api_url'] ?? '');
                $api_username= trim($_POST['api_username'] ?? '');
                $api_key     = trim($_POST['api_key'] ?? '');
                $sender_name = trim($_POST['sender_name'] ?? '');
                $status      = $_POST['status'] ?? 'disabled';

                if ($api_key === '') {
                    $conn->prepare("
                        UPDATE sms_settings SET provider=?, api_url=?, api_username=?, sender_name=?, status=? WHERE id=1
                    ")->execute([$provider, $api_url, $api_username, $sender_name, $status]);
                } else {
                    $conn->prepare("
                        UPDATE sms_settings SET provider=?, api_url=?, api_username=?, api_key=?, sender_name=?, status=? WHERE id=1
                    ")->execute([$provider, $api_url, $api_username, $api_key, $sender_name, $status]);
                }
                echo json_encode(['success' => true]);
                break;
            }

            case 'test_sms': {
                $phone = trim($_POST['phone'] ?? '');
                if (empty($phone)) { echo json_encode(['error' => 'يرجى إدخال رقم الهاتف.']); break; }
                [$ok, $note] = comm_send_sms($conn, $phone, 'This is a test message from Alkhalil Madrasa Management System.');
                echo json_encode(['success' => $ok, 'note' => $note]);
                break;
            }

            case 'get_bulk_count': {
                $bulk_type = $_POST['bulk_type'] ?? '';
                $count = 0;
                if ($bulk_type === 'attendance') {
                    $count = (int) $conn->query("
                        SELECT COUNT(*) FROM attendance a
                        INNER JOIN students s ON s.id = a.student_id
                        INNER JOIN parents p ON p.id = s.parent_id
                        WHERE a.attendance_date = CURDATE() AND a.status = 'absent'
                    ")->fetchColumn();
                } elseif ($bulk_type === 'finance') {
                    $month = date('Y-m');
                    $stmt = $conn->prepare("
                        SELECT p.id, c.total_fee, COALESCE(SUM(pay.amount), 0) AS paid
                        FROM parents p
                        INNER JOIN contracts c ON c.parent_id = p.id
                        LEFT JOIN payments pay ON pay.parent_id = p.id AND pay.payment_month = ? AND pay.status = 'completed'
                        WHERE p.status = 'active'
                        GROUP BY p.id, c.total_fee
                        HAVING (c.total_fee - paid) > 0
                    ");
                    $stmt->execute([$month]);
                    $count = count($stmt->fetchAll());
                }
                echo json_encode(['count' => $count]);
                break;
            }

            case 'check_recent_send': {
                $minutes = 15;
                $bulk_type = $_POST['bulk_type'] ?? '';
                $parentIds = json_decode($_POST['parent_ids'] ?? '[]', true) ?: [];

                if ($bulk_type) {
                    $stmt = $conn->prepare("
                        SELECT COUNT(*) FROM message_history
                        WHERE message_type = ? AND created_at >= (NOW() - INTERVAL ? MINUTE)
                    ");
                    $stmt->execute([$bulk_type . '_bulk', $minutes]);
                    $recent = (int) $stmt->fetchColumn();
                } elseif (!empty($parentIds)) {
                    $ph = implode(',', array_fill(0, count($parentIds), '?'));
                    $stmt = $conn->prepare("
                        SELECT COUNT(*) FROM message_history
                        WHERE parent_id IN ($ph) AND created_at >= (NOW() - INTERVAL $minutes MINUTE)
                    ");
                    $stmt->execute($parentIds);
                    $recent = (int) $stmt->fetchColumn();
                } else {
                    $recent = 0;
                }
                echo json_encode(['recent_count' => $recent, 'minutes' => $minutes]);
                break;
            }

            case 'send_bulk_special': {
                $bulk_type   = $_POST['bulk_type'] ?? '';
                $template    = trim($_POST['message'] ?? '');
                $template_id = intval($_POST['template_id'] ?? 0);
                $channel     = trim($_POST['channel'] ?? 'both');
                if (!in_array($channel, ['sms', 'in_app', 'both'], true)) { $channel = 'both'; }
                if (empty($template)) { echo json_encode(['error' => 'الرسالة فارغة.']); break; }

                $sent = 0; $failed = 0; $total = 0;

                if ($bulk_type === 'attendance') {
                    $rows = $conn->query("
                        SELECT s.full_name AS student_name, p.id AS parent_id, p.full_name AS parent_name, p.phone, a.attendance_date
                        FROM attendance a
                        INNER JOIN students s ON s.id = a.student_id
                        INNER JOIN parents p ON p.id = s.parent_id
                        WHERE a.attendance_date = CURDATE() AND a.status = 'absent'
                    ")->fetchAll(PDO::FETCH_ASSOC);
                    $total = count($rows);
                    foreach ($rows as $r) {
                        $msg = comm_render($template, ['{parent_name}' => $r['parent_name'], '{student_name}' => $r['student_name'], '{absent_date}' => $r['attendance_date']]);
                        [$ok, $note] = comm_dispatch($conn, $r['parent_id'], $r['parent_name'], $r['phone'], $msg, 'attendance_bulk', $template_id, $channel);
                        $ok ? $sent++ : $failed++;
                    }
                } elseif ($bulk_type === 'finance') {
                    $month = date('Y-m');
                    $stmt = $conn->prepare("
                        SELECT p.id AS parent_id, p.full_name AS parent_name, p.phone, c.total_fee,
                            COALESCE(SUM(pay.amount), 0) AS paid
                        FROM parents p
                        INNER JOIN contracts c ON c.parent_id = p.id
                        LEFT JOIN payments pay ON pay.parent_id = p.id AND pay.payment_month = ? AND pay.status = 'completed'
                        WHERE p.status = 'active'
                        GROUP BY p.id, p.full_name, p.phone, c.total_fee
                    ");
                    $stmt->execute([$month]);
                    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as $r) {
                        $remaining = max(0, round($r['total_fee'] - $r['paid'], 2));
                        if ($remaining <= 0) continue;
                        $total++;
                        $msg = comm_render($template, ['{parent_name}' => $r['parent_name'], '{amount}' => number_format($r['total_fee'], 2), '{balance}' => number_format($remaining, 2)]);
                        [$ok, $note] = comm_dispatch($conn, $r['parent_id'], $r['parent_name'], $r['phone'], $msg, 'finance_bulk', $template_id, $channel);
                        $ok ? $sent++ : $failed++;
                    }
                } else {
                    echo json_encode(['error' => 'نوع غير صالح.']); break;
                }

                echo json_encode(['total' => $total, 'sent' => $sent, 'failed' => $failed]);
                break;
            }

            default:
                echo json_encode(['error' => 'Unknown action']);
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => 'خطأ في قاعدة البيانات: ' . $e->getMessage()]);
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>مركز التواصل - معهد الخليل</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
/* ============ COMMUNICATION — Advanced UI + Full Responsive ============ */
* { font-family: 'Cairo', sans-serif; }
html { scroll-behavior: smooth; }
body { overflow-x: hidden; }

.comm-wrap {
    --cm-primary: #0F5132;
    --cm-primary-dark: #0a3d25;
    --cm-primary-light: #1a7a4a;
    --cm-gold: #D4AF37;
    --cm-gold-light: #e8c84a;
    --cm-bg: #f8fafc;
    --cm-text: #0f172a;
    --cm-text-light: #64748b;
    --cm-success: #16a34a;
    --cm-danger: #dc2626;
    --cm-warning: #ca8a04;
    --cm-info: #2563eb;
    --cm-border: #e2e8f0;
}

/* ---- Page Header ---- */
.cm-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin: 4px 0 22px;
}
.cm-header-info h2 {
    color: var(--cm-primary);
    font-size: 22px;
    margin: 0 0 4px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.cm-header-info h2 i { color: var(--cm-gold); }
.cm-header-info p {
    font-size: 13px;
    color: #94a3b8;
    margin: 0;
}
.cm-header-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
}

/* ---- Info Banner ---- */
.cm-info-banner {
    background: linear-gradient(135deg, #eff6ff, #dbeafe);
    border: 1.5px solid #93c5fd;
    border-radius: 14px;
    padding: 14px 20px;
    margin-bottom: 22px;
    color: #1e40af;
    font-size: 13.5px;
    display: flex;
    align-items: center;
    gap: 12px;
    line-height: 1.6;
}
.cm-info-banner i {
    font-size: 22px;
    color: #2563eb;
    flex-shrink: 0;
}
.cm-info-banner strong { color: #1e3a8a; }

/* ---- Cards Grid ---- */
.cm-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 22px;
}
.cm-card {
    background: #fff;
    border-radius: 16px;
    padding: 22px 18px;
    text-align: center;
    cursor: pointer;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    border: 2px solid transparent;
    transition: all 0.25s ease;
    position: relative;
    overflow: hidden;
}
.cm-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 4px;
    background: var(--cm-primary);
    opacity: 0;
    transition: opacity 0.25s;
}
.cm-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
    border-color: var(--cm-gold);
}
.cm-card:hover::before { opacity: 1; }
.cm-card.active {
    border-color: var(--cm-primary);
    background: linear-gradient(160deg, #fff, #ecfdf5);
    box-shadow: 0 8px 24px rgba(15, 81, 50, 0.15);
}
.cm-card.active::before { opacity: 1; }
.cm-card-icon {
    width: 56px;
    height: 56px;
    border-radius: 14px;
    background: linear-gradient(135deg, #d1fae5, #a7f3d0);
    color: var(--cm-primary);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    margin-bottom: 12px;
    transition: all 0.25s;
}
.cm-card.active .cm-card-icon {
    background: linear-gradient(135deg, var(--cm-primary), var(--cm-primary-light));
    color: var(--cm-gold);
    box-shadow: 0 6px 16px rgba(15, 81, 50, 0.3);
}
.cm-card h5 {
    font-size: 15px;
    color: var(--cm-primary);
    margin: 0 0 4px;
    font-weight: 800;
}
.cm-card small {
    color: #94a3b8;
    font-size: 11.5px;
    font-weight: 500;
}

/* ---- Nav Tabs (Mobile friendly) ---- */
.cm-nav-tabs {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 20px;
    padding: 6px;
    background: #fff;
    border-radius: 14px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}
.cm-nav-tab {
    background: transparent;
    border: none;
    color: var(--cm-text-light);
    padding: 10px 18px;
    border-radius: 10px;
    font-family: 'Cairo', sans-serif;
    font-size: 13.5px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    white-space: nowrap;
    flex-shrink: 0;
}
.cm-nav-tab:hover { background: #f1f5f9; color: var(--cm-primary); }
.cm-nav-tab.active {
    background: linear-gradient(135deg, var(--cm-primary), var(--cm-primary-light));
    color: #fff;
    box-shadow: 0 4px 12px rgba(15, 81, 50, 0.25);
}
.cm-nav-tab.active i { color: var(--cm-gold); }
.cm-nav-tab i { font-size: 14px; }

/* ---- Panels ---- */
.cm-panel {
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.06);
    overflow: hidden;
    margin-bottom: 24px;
    display: none;
}
.cm-panel.active { display: block; animation: cmFadeIn 0.25s ease; }
@keyframes cmFadeIn {
    from { opacity: 0; transform: translateY(8px); }
    to { opacity: 1; transform: translateY(0); }
}

.cm-panel-header {
    background: linear-gradient(135deg, var(--cm-primary), var(--cm-primary-light));
    padding: 18px 24px;
    color: #fff;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
.cm-panel-header h3 {
    margin: 0;
    font-size: 16px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #fff;
    font-weight: 800;
}
.cm-panel-header h3 i { color: var(--cm-gold); }
.cm-panel-header .cm-badge {
    background: rgba(255, 255, 255, 0.18);
    padding: 5px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}
.cm-panel-body { padding: 24px; }

/* ---- Alerts ---- */
.cm-alert {
    padding: 14px 18px;
    border-radius: 12px;
    font-size: 13.5px;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 10px;
    line-height: 1.5;
}
.cm-alert i { font-size: 18px; flex-shrink: 0; }
.cm-alert-danger {
    background: #fee2e2;
    color: #991b1b;
    border-right: 4px solid var(--cm-danger);
}
.cm-alert-danger i { color: var(--cm-danger); }
.cm-alert-success {
    background: #d1fae5;
    color: #065f46;
    border-right: 4px solid var(--cm-success);
}
.cm-alert-success i { color: var(--cm-success); }
.cm-alert-info {
    background: #dbeafe;
    color: #1e40af;
    border-right: 4px solid var(--cm-info);
}
.cm-alert-info i { color: var(--cm-info); }

/* ---- Form ---- */
.cm-field { margin-bottom: 16px; }
.cm-field label {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: var(--cm-primary);
    margin-bottom: 6px;
}
.cm-field label .req { color: var(--cm-danger); }
.cm-field input[type="text"],
.cm-field input[type="password"],
.cm-field input[type="number"],
.cm-field select,
.cm-field textarea {
    width: 100%;
    padding: 11px 14px;
    border: 1.5px solid var(--cm-border);
    border-radius: 10px;
    font-family: 'Cairo', sans-serif;
    font-size: 13.5px;
    background: #f8fafc;
    color: var(--cm-text);
    transition: all 0.2s;
}
.cm-field input:focus,
.cm-field select:focus,
.cm-field textarea:focus {
    outline: none;
    border-color: var(--cm-primary);
    background: #fff;
    box-shadow: 0 0 0 3px rgba(15, 81, 50, 0.1);
}
.cm-field textarea { resize: vertical; min-height: 100px; line-height: 1.6; }
.cm-field-hint {
    font-size: 11.5px;
    color: #94a3b8;
    margin-top: 4px;
    display: flex;
    align-items: center;
    gap: 5px;
}

/* ---- Buttons ---- */
.cm-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 22px;
    border-radius: 12px;
    font-size: 13.5px;
    font-weight: 700;
    border: none;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s ease;
    font-family: 'Cairo', sans-serif;
    white-space: nowrap;
}
.cm-btn:disabled { opacity: 0.6; cursor: not-allowed; }
.cm-btn-primary {
    background: linear-gradient(135deg, var(--cm-primary), var(--cm-primary-light));
    color: #fff;
    box-shadow: 0 4px 14px rgba(15, 81, 50, 0.3);
}
.cm-btn-primary:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(15, 81, 50, 0.4);
}
.cm-btn-primary i { color: var(--cm-gold); }
.cm-btn-danger {
    background: linear-gradient(135deg, #dc2626, #ef4444);
    color: #fff;
    box-shadow: 0 4px 14px rgba(220, 38, 38, 0.3);
}
.cm-btn-danger:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(220, 38, 38, 0.4);
}
.cm-btn-success {
    background: linear-gradient(135deg, #16a34a, #22c55e);
    color: #fff;
    box-shadow: 0 4px 14px rgba(22, 163, 74, 0.3);
}
.cm-btn-success:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 8px 22px rgba(22, 163, 74, 0.4);
}
.cm-btn-ghost {
    background: #fff;
    color: var(--cm-text-light);
    border: 1.5px solid var(--cm-border);
}
.cm-btn-ghost:hover:not(:disabled) {
    border-color: var(--cm-primary);
    color: var(--cm-primary);
    background: #f8fafc;
}
.cm-btn-sm { padding: 8px 14px; font-size: 12px; border-radius: 9px; }
.cm-btn-icon {
    width: 34px;
    height: 34px;
    padding: 0;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

/* ---- Table ---- */
.cm-table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
.cm-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
    min-width: 700px;
}
.cm-table thead th {
    background: #f8fafc;
    color: var(--cm-text-light);
    padding: 12px 14px;
    text-align: right;
    font-weight: 700;
    font-size: 12px;
    white-space: nowrap;
    border-bottom: 2px solid #eef2f6;
}
.cm-table tbody tr {
    border-bottom: 1px solid #f1f5f9;
    transition: background 0.15s;
}
.cm-table tbody tr:hover { background: #f8fafc; }
.cm-table tbody tr:last-child { border-bottom: none; }
.cm-table tbody td {
    padding: 12px 14px;
    vertical-align: middle;
    color: var(--cm-text);
}

/* ---- Badges ---- */
.cm-badge-status {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 11.5px;
    font-weight: 800;
    white-space: nowrap;
}
.cm-badge-status i { font-size: 10px; }
.cm-badge-status.success { background: #d1fae5; color: #059669; }
.cm-badge-status.failed  { background: #fee2e2; color: #dc2626; }
.cm-badge-status.active  { background: #d1fae5; color: #059669; }
.cm-badge-status.inactive{ background: #f1f5f9; color: #64748b; }

.cm-badge-channel {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 8px;
    font-size: 11.5px;
    font-weight: 700;
    background: #eff6ff;
    color: #1d4ed8;
}
.cm-badge-channel i { font-size: 10px; }
.cm-badge-type {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    background: #f1f5f9;
    color: #475569;
}

/* ---- Filter Bar ---- */
.cm-filter-bar {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
    margin-bottom: 18px;
    padding: 14px 18px;
    background: #f8fafc;
    border-radius: 12px;
}
.cm-filter-bar input,
.cm-filter-bar select {
    padding: 9px 14px;
    border: 1.5px solid var(--cm-border);
    border-radius: 10px;
    font-family: 'Cairo', sans-serif;
    font-size: 13px;
    background: #fff;
    color: var(--cm-text);
    flex: 1;
    min-width: 150px;
}
.cm-filter-bar input:focus,
.cm-filter-bar select:focus {
    outline: none;
    border-color: var(--cm-primary);
    box-shadow: 0 0 0 3px rgba(15, 81, 50, 0.1);
}
.cm-filter-bar button {
    padding: 9px 18px;
    border-radius: 10px;
    background: var(--cm-primary);
    color: #fff;
    border: none;
    font-family: 'Cairo', sans-serif;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.cm-filter-bar button:hover { background: var(--cm-primary-light); }

/* ---- Settings form grid ---- */
.cm-form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 16px;
}
.cm-form-grid .cm-field-full { grid-column: 1 / -1; }

/* ---- Test result box ---- */
.cm-test-result {
    margin-top: 16px;
    padding: 14px 18px;
    border-radius: 12px;
    font-size: 13px;
    display: none;
}
.cm-test-result.show { display: block; animation: cmFadeIn 0.25s ease; }
.cm-test-result.success { background: #d1fae5; color: #065f46; border-right: 4px solid var(--cm-success); }
.cm-test-result.error   { background: #fee2e2; color: #991b1b; border-right: 4px solid var(--cm-danger); }

/* ---- Modal ---- */
.cm-modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.55);
    z-index: 3000;
    align-items: center;
    justify-content: center;
    padding: 20px;
    animation: cmFadeIn 0.2s ease;
}
.cm-modal-overlay.show { display: flex; }
.cm-modal {
    background: #fff;
    border-radius: 18px;
    width: 100%;
    max-width: 540px;
    max-height: 92vh;
    overflow-y: auto;
    box-shadow: 0 25px 60px rgba(0, 0, 0, 0.3);
    animation: cmSlideUp 0.3s ease;
}
@keyframes cmSlideUp {
    from { transform: translateY(30px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}
.cm-modal-header {
    background: linear-gradient(135deg, var(--cm-primary), var(--cm-primary-light));
    padding: 20px 24px;
    color: #fff;
    border-radius: 18px 18px 0 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: sticky;
    top: 0;
    z-index: 10;
}
.cm-modal-header h3 {
    margin: 0;
    font-size: 16px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #fff;
}
.cm-modal-header h3 i { color: var(--cm-gold); }
.cm-modal-close {
    background: rgba(255, 255, 255, 0.15);
    border: none;
    color: #fff;
    width: 34px;
    height: 34px;
    border-radius: 9px;
    cursor: pointer;
    font-size: 16px;
    transition: background 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
}
.cm-modal-close:hover { background: rgba(255, 255, 255, 0.25); }
.cm-modal-body { padding: 22px; }
.cm-modal-footer {
    display: flex;
    gap: 10px;
    justify-content: flex-end;
    padding: 16px 22px;
    border-top: 1px solid #f1f5f9;
    background: #f8fafc;
    border-radius: 0 0 18px 18px;
    flex-wrap: wrap;
}
.cm-modal-footer .cm-btn { padding: 10px 20px; font-size: 13px; }

/* ---- Preview box ---- */
.cm-preview-box {
    background: #f8fafc;
    border: 1.5px dashed var(--cm-border);
    border-radius: 12px;
    padding: 16px;
    margin-bottom: 14px;
}
.cm-preview-box .label {
    font-size: 12px;
    color: var(--cm-text-light);
    font-weight: 700;
    margin-bottom: 6px;
    display: block;
}
.cm-preview-box .value {
    font-size: 13.5px;
    color: var(--cm-text);
    font-weight: 600;
}
.cm-preview-message {
    background: #fff;
    border: 1px solid var(--cm-border);
    border-radius: 10px;
    padding: 14px;
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--cm-text);
    white-space: pre-wrap;
    word-break: break-word;
}

/* ---- Channel Radio ---- */
.cm-radio-group {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 8px;
}
.cm-radio-option {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px;
    border: 2px solid var(--cm-border);
    border-radius: 10px;
    font-size: 12.5px;
    font-weight: 700;
    color: var(--cm-text-light);
    cursor: pointer;
    transition: all 0.2s;
    background: #fff;
}
.cm-radio-option:hover { border-color: var(--cm-primary); }
.cm-radio-option input[type="radio"] {
    accent-color: var(--cm-primary);
    cursor: pointer;
}
.cm-radio-option input[type="radio"]:checked + span {
    color: var(--cm-primary);
}
.cm-radio-option:has(input:checked) {
    border-color: var(--cm-primary);
    background: #ecfdf5;
    color: var(--cm-primary);
}
.cm-radio-option i { color: var(--cm-primary); font-size: 12px; }

/* ---- Loading ---- */
.cm-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px;
    color: var(--cm-primary);
    gap: 10px;
    font-size: 14px;
    font-weight: 600;
}
.cm-loading i { font-size: 24px; }

/* ---- Empty state ---- */
.cm-empty {
    text-align: center;
    padding: 50px 20px;
    color: #94a3b8;
}
.cm-empty i {
    font-size: 48px;
    margin-bottom: 14px;
    display: block;
    color: #cbd5e1;
}
.cm-empty p { font-size: 13.5px; margin: 0; }

/* ============ RESPONSIVE ============ */
@media (max-width: 992px) {
    .cm-cards { grid-template-columns: repeat(2, 1fr); }
}

@media (max-width: 768px) {
    .cm-header { flex-direction: column; align-items: stretch; }
    .cm-header-actions { justify-content: stretch; }
    .cm-header-actions .cm-btn { flex: 1; justify-content: center; }
    .cm-header-info h2 { font-size: 18px; }
    
    .cm-info-banner { padding: 12px 16px; font-size: 12.5px; flex-direction: column; align-items: flex-start; gap: 8px; }
    .cm-info-banner i { font-size: 20px; }
    
    .cm-cards { grid-template-columns: repeat(2, 1fr); gap: 10px; }
    .cm-card { padding: 16px 12px; }
    .cm-card-icon { width: 44px; height: 44px; font-size: 18px; }
    .cm-card h5 { font-size: 13px; }
    .cm-card small { font-size: 10px; }
    
    .cm-panel-header { padding: 14px 18px; }
    .cm-panel-header h3 { font-size: 14px; }
    .cm-panel-body { padding: 16px; }
    
    /* Filter bar stacks vertically */
    .cm-filter-bar {
        flex-direction: column;
        align-items: stretch;
        padding: 12px;
    }
    .cm-filter-bar input,
    .cm-filter-bar select,
    .cm-filter-bar button { width: 100%; }
    
    /* Form grid single column */
    .cm-form-grid { grid-template-columns: 1fr; }
    
    /* Radio group stacks */
    .cm-radio-group { flex-direction: column; }
    .cm-radio-option { width: 100%; justify-content: flex-start; }
    
    /* Modal footer stacks */
    .cm-modal-footer { flex-direction: column-reverse; }
    .cm-modal-footer .cm-btn { width: 100%; justify-content: center; }
    
    /* Nav tabs scrollable horizontally */
    .cm-nav-tabs {
        padding: 4px;
        margin-bottom: 14px;
    }
    .cm-nav-tab {
        padding: 8px 14px;
        font-size: 12.5px;
    }
    .cm-nav-tab span { display: none; }
    .cm-nav-tab i { font-size: 15px; }
}

@media (max-width: 480px) {
    .cm-cards { grid-template-columns: 1fr; }
    .cm-modal { border-radius: 0; max-height: 100vh; }
    .cm-modal-header { border-radius: 0; }
    .cm-modal-footer { border-radius: 0; }
    .cm-modal-overlay { padding: 0; }
}

/* ---- Print ---- */
@media print {
    .cm-header-actions,
    .cm-nav-tabs,
    .cm-filter-bar,
    .cm-btn,
    .cm-modal-close { display: none !important; }
    .cm-panel { box-shadow: none !important; }
}
</style>
</head>
<body>

<?php include('../includes/sidebar.php'); ?>

<div class="main-content comm-wrap" id="commWrap">

    <header class="topbar">
        <button id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <h2><i class="fas fa-comments"></i> مركز التواصل</h2>
        <div class="header-right">
            <div class="profile"><i class="fas fa-user"></i><span><?= htmlspecialchars($_SESSION['username'] ?? '') ?></span></div>
        </div>
    </header>

    <!-- ========== HEADER ========== -->
    <div class="cm-header">
        <div class="cm-header-info">
            <h2><i class="fas fa-comments"></i> إعدادات التواصل والسجلات</h2>
            <p>إدارة رسائل الطوارئ، القوالب، السجل، وإعدادات بوابة SMS</p>
        </div>
        <div class="cm-header-actions">
            <a href="communication.php?action=export_history_csv" class="cm-btn cm-btn-ghost">
                <i class="fas fa-file-csv"></i> تصدير السجل
            </a>
        </div>
    </div>

    <!-- ========== INFO BANNER ========== -->
  <!--  <div class="cm-info-banner">
        <i class="fas fa-circle-info"></i>
        <div>
            إرسال الرسائل الآن مباشر من كل قسم: <strong>ولي الأمر</strong> (من صفحته)، <strong>أولياء الأمور</strong> (فردي أو جماعي)،
            <strong>متابعة الغياب</strong>، <strong>المتأخرات المالية</strong>، و<strong>نتائج الاختبارات</strong>. هذه الصفحة مخصصة
            لرسائل الطوارئ، القوالب، السجل، والإعدادات فقط.
        </div>
    </div>-->

    <!-- ========== CARDS ========== -->
    <div class="cm-cards">
        <div class="cm-card active" data-tab="emergency">
            <div class="cm-card-icon"><i class="fas fa-bell"></i></div>
            <h5>رسائل الطوارئ</h5>
            <small>Emergency Messages</small>
        </div>
        <div class="cm-card" data-tab="templates">
            <div class="cm-card-icon"><i class="fas fa-file-lines"></i></div>
            <h5>قوالب الرسائل</h5>
            <small>Message Templates</small>
        </div>
        <div class="cm-card" data-tab="history">
            <div class="cm-card-icon"><i class="fas fa-clock-rotate-left"></i></div>
            <h5>سجل الرسائل</h5>
            <small>Message History</small>
        </div>
        <div class="cm-card" data-tab="settings">
            <div class="cm-card-icon"><i class="fas fa-satellite-dish"></i></div>
            <h5>إعدادات التواصل</h5>
            <small>Communication Settings</small>
        </div>
    </div>

    <!-- ========== NAV TABS ========== -->
    <div class="cm-nav-tabs">
        <button class="cm-nav-tab active" data-tab="emergency">
            <i class="fas fa-bell"></i> <span>الطوارئ</span>
        </button>
        <button class="cm-nav-tab" data-tab="templates">
            <i class="fas fa-file-lines"></i> <span>القوالب</span>
        </button>
        <button class="cm-nav-tab" data-tab="history">
            <i class="fas fa-clock-rotate-left"></i> <span>السجل</span>
        </button>
        <button class="cm-nav-tab" data-tab="settings">
            <i class="fas fa-satellite-dish"></i> <span>الإعدادات</span>
        </button>
    </div>

    <!-- ========== PANEL: EMERGENCY ========== -->
    <div class="cm-panel active" id="panel-emergency">
        <div class="cm-panel-header">
            <h3><i class="fas fa-bell"></i> رسائل الطوارئ</h3>
            <span class="cm-badge">إرسال جماعي</span>
        </div>
        <div class="cm-panel-body">
            <div class="cm-alert cm-alert-danger">
                <i class="fas fa-triangle-exclamation"></i>
                <div>سيتم إرسال هذه الرسالة فوراً إلى <strong id="emgCount">...</strong> ولي أمر نشط.</div>
            </div>

            <div class="cm-field">
                <label>قالب طوارئ سريع</label>
                <select id="emgTemplate" onchange="commFillEmergencyTemplate()">
                    <option value="">— اختر قالب أو اكتب رسالة مخصصة —</option>
                </select>
            </div>

            <div class="cm-field">
                <label>نص الرسالة <span class="req">*</span></label>
                <textarea id="emgMessage" rows="5" placeholder="مثال: تم إغلاق المعهد اليوم بسبب..."></textarea>
                <div class="cm-field-hint">
                    <i class="fas fa-info-circle"></i>
                    يمكنك استخدام: {parent_name} — اسم ولي الأمر
                </div>
            </div>

            <button type="button" class="cm-btn cm-btn-danger" onclick="commPreview()">
                <i class="fas fa-paper-plane"></i> معاينة وإرسال للجميع
            </button>
        </div>
    </div>

    <!-- ========== PANEL: TEMPLATES ========== -->
    <div class="cm-panel" id="panel-templates">
        <div class="cm-panel-header">
            <h3><i class="fas fa-file-lines"></i> قوالب الرسائل</h3>
            <button type="button" class="cm-btn cm-btn-primary cm-btn-sm" onclick="commOpenTemplateModal()">
                <i class="fas fa-plus"></i> قالب جديد
            </button>
        </div>
        <div class="cm-panel-body">
            <div class="cm-table-wrap">
                <table class="cm-table">
                    <thead>
                        <tr>
                            <th>الاسم</th>
                            <th>النوع</th>
                            <th>الحالة</th>
                            <th>تاريخ الإنشاء</th>
                            <th style="text-align:center;">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody id="templatesBody">
                        <tr><td colspan="5"><div class="cm-loading"><i class="fas fa-spinner fa-spin"></i> جاري التحميل...</div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ========== PANEL: HISTORY ========== -->
    <div class="cm-panel" id="panel-history">
        <div class="cm-panel-header">
            <h3><i class="fas fa-clock-rotate-left"></i> سجل الرسائل</h3>
            <span class="cm-badge">آخر 100 رسالة</span>
        </div>
        <div class="cm-panel-body">
            <div class="cm-filter-bar">
                <input type="text" id="histSearch" placeholder="ابحث بالاسم أو الهاتف...">
                <select id="histType">
                    <option value="any">كل الأنواع</option>
                    <option value="individual">فردية</option>
                    <option value="selected">محددين</option>
                    <option value="all">جميع أولياء الأمور</option>
                    <option value="attendance_individual">حضور - فردي</option>
                    <option value="attendance_bulk">حضور - جماعي</option>
                    <option value="finance_individual">مالية - فردي</option>
                    <option value="finance_bulk">مالية - جماعي</option>
                    <option value="exam_reminder">تذكير اختبار</option>
                    <option value="exam_result">نتيجة اختبار</option>
                    <option value="emergency">طوارئ</option>
                </select>
                <button type="button" onclick="commLoadHistory()">
                    <i class="fas fa-magnifying-glass"></i> بحث
                </button>
            </div>

            <div class="cm-table-wrap">
                <table class="cm-table">
                    <thead>
                        <tr>
                            <th>المستلم</th>
                            <th>الهاتف</th>
                            <th>النوع</th>
                            <th>القناة</th>
                            <th>القالب</th>
                            <th>أرسلها</th>
                            <th>الحالة</th>
                            <th>التاريخ</th>
                        </tr>
                    </thead>
                    <tbody id="historyBody">
                        <tr><td colspan="8"><div class="cm-loading"><i class="fas fa-spinner fa-spin"></i> جاري التحميل...</div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ========== PANEL: SETTINGS ========== -->
    <div class="cm-panel" id="panel-settings">
        <div class="cm-panel-header">
            <h3><i class="fas fa-satellite-dish"></i> إعدادات التواصل</h3>
            <span class="cm-badge">SMS Gateway</span>
        </div>
        <div class="cm-panel-body">
            <form id="settingsForm">
                <div class="cm-form-grid">
                    <div class="cm-field">
                        <label>مزود الخدمة</label>
                        <input type="text" name="provider" id="setProvider" placeholder="hormuud">
                    </div>
                    <div class="cm-field">
                        <label>اسم المرسل</label>
                        <input type="text" name="sender_name" id="setSender" maxlength="20" placeholder="Alkhalil">
                    </div>
                    <div class="cm-field cm-field-full">
                        <label>API URL</label>
                        <input type="text" name="api_url" id="setUrl" placeholder="https://api.hormuud.com/api/sms/Send">
                    </div>
                    <div class="cm-field">
                        <label>API Username</label>
                        <input type="text" name="api_username" id="setUsername">
                    </div>
                    <div class="cm-field">
                        <label>API Key (Password)</label>
                        <input type="password" name="api_key" id="setKey" placeholder="اتركه فارغاً للإبقاء على القيمة الحالية">
                        <div class="cm-field-hint" id="setKeyHint"></div>
                    </div>
                    <div class="cm-field">
                        <label>حالة التواصل</label>
                        <select name="status" id="setStatus">
                            <option value="enabled">مفعّل (Enabled)</option>
                            <option value="disabled">معطّل (Disabled)</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="cm-btn cm-btn-primary" style="margin-top:10px;">
                    <i class="fas fa-save"></i> حفظ الإعدادات
                </button>
            </form>

            <hr style="margin: 26px 0; border: none; border-top: 2px dashed #e2e8f0;">

            <h4 style="color: var(--cm-primary); font-size: 15px; margin-bottom: 12px; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-vial" style="color: var(--cm-gold);"></i>
                اختبار الاتصال
            </h4>

            <div class="cm-filter-bar" style="background: #eff6ff;">
                <input type="text" id="testPhone" placeholder="رقم الهاتف (مثال: 0612345678)" style="flex: 1;">
                <button type="button" onclick="commTestSms()" style="background: #2563eb;">
                    <i class="fas fa-paper-plane"></i> إرسال SMS تجريبي
                </button>
            </div>

            <div class="cm-test-result" id="testResult"></div>
        </div>
    </div>

</div>

<!-- ========== MODAL: PREVIEW ========== -->
<div class="cm-modal-overlay" id="previewModal">
    <div class="cm-modal">
        <div class="cm-modal-header">
            <h3><i class="fas fa-eye"></i> معاينة الرسالة</h3>
            <button type="button" class="cm-modal-close" onclick="commCloseModal('previewModal')">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="cm-modal-body">
            <div class="cm-preview-box">
                <span class="label">عدد المستلمين</span>
                <span class="value" id="pvCount">0</span>
            </div>

            <div class="cm-preview-box">
                <span class="label">القالب</span>
                <span class="value" id="pvTemplate">بدون قالب</span>
            </div>

            <div class="cm-preview-box" style="background:#fff;border-style:solid;">
                <span class="label">نص الرسالة</span>
                <div class="cm-preview-message" id="pvMessage"></div>
            </div>

            <div class="cm-field">
                <label>طريقة الإرسال</label>
                <div class="cm-radio-group">
                    <label class="cm-radio-option">
                        <input type="radio" name="pvChannel" value="both" checked>
                        <i class="fas fa-paper-plane"></i>
                        <span>SMS + إشعار</span>
                    </label>
                    <label class="cm-radio-option">
                        <input type="radio" name="pvChannel" value="in_app">
                        <i class="fas fa-mobile-screen"></i>
                        <span>إشعار فقط</span>
                    </label>
                    <label class="cm-radio-option">
                        <input type="radio" name="pvChannel" value="sms">
                        <i class="fas fa-comment-sms"></i>
                        <span>SMS فقط</span>
                    </label>
                </div>
            </div>

            <div id="pvSendResult" style="margin-top:14px;"></div>
        </div>
        <div class="cm-modal-footer">
            <button type="button" class="cm-btn cm-btn-ghost" onclick="commCloseModal('previewModal')">إلغاء</button>
            <button type="button" class="cm-btn cm-btn-success" id="pvSendBtn" onclick="commConfirmSend()">
                <i class="fas fa-paper-plane"></i> تأكيد الإرسال
            </button>
        </div>
    </div>
</div>

<!-- ========== MODAL: TEMPLATE ========== -->
<div class="cm-modal-overlay" id="templateModal">
    <div class="cm-modal">
        <div class="cm-modal-header">
            <h3><i class="fas fa-file-lines"></i> <span id="tplModalTitle">قالب رسالة</span></h3>
            <button type="button" class="cm-modal-close" onclick="commCloseModal('templateModal')">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="cm-modal-body">
            <input type="hidden" id="tplId">

            <div class="cm-field">
                <label>نوع القالب <span class="req">*</span></label>
                <select id="tplType">
                    <option value="attendance">حضور (Attendance)</option>
                    <option value="finance">مالية (Finance Reminder)</option>
                    <option value="exam_reminder">تذكير اختبار (Exam Reminder)</option>
                    <option value="exam_result">نتيجة اختبار (Exam Result)</option>
                    <option value="holiday">عطلة (Holiday)</option>
                    <option value="emergency">طوارئ (Emergency)</option>
                    <option value="general">إعلان عام (General)</option>
                </select>
            </div>

            <div class="cm-field">
                <label>اسم القالب <span class="req">*</span></label>
                <input type="text" id="tplName" placeholder="مثال: تذكير بغياب الطالب">
            </div>

            <div class="cm-field">
                <label>نص الرسالة <span class="req">*</span></label>
                <textarea id="tplBody" rows="5" placeholder="استخدم المتغيرات: {parent_name} {student_name} {amount} {balance}"></textarea>
                <div class="cm-field-hint">
                    <i class="fas fa-info-circle"></i>
                    المتغيرات المتاحة: {parent_name} {student_name} {amount} {balance} {score} {grade}
                </div>
            </div>

            <div class="cm-field">
                <label>الحالة</label>
                <select id="tplStatus">
                    <option value="active">نشط (Active)</option>
                    <option value="inactive">متوقف (Inactive)</option>
                </select>
            </div>
        </div>
        <div class="cm-modal-footer">
            <button type="button" class="cm-btn cm-btn-ghost" onclick="commCloseModal('templateModal')">إلغاء</button>
            <button type="button" class="cm-btn cm-btn-primary" onclick="commSaveTemplate()">
                <i class="fas fa-save"></i> حفظ القالب
            </button>
        </div>
    </div>
</div>

<script src="../assets/js/dashboard.js"></script>
<script>
/* ============ STATE ============ */
let commState = { templates: [], pending: null, activeTab: 'emergency' };

/* ============ MODAL HELPERS ============ */
function commOpenModal(id) {
    document.getElementById(id).classList.add('show');
    document.body.style.overflow = 'hidden';
}
function commCloseModal(id) {
    document.getElementById(id).classList.remove('show');
    document.body.style.overflow = '';
}
document.querySelectorAll('.cm-modal-overlay').forEach(m => {
    m.addEventListener('click', e => {
        if (e.target === m) commCloseModal(m.id);
    });
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.querySelectorAll('.cm-modal-overlay.show').forEach(m => commCloseModal(m.id));
    }
});

/* ============ TAB SWITCHING ============ */
function commShowTab(tab) {
    commState.activeTab = tab;
    document.querySelectorAll('.cm-panel').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.cm-nav-tab').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.cm-card').forEach(c => c.classList.remove('active'));

    const panel = document.getElementById('panel-' + tab);
    if (panel) panel.classList.add('active');

    const navBtn = document.querySelector(`.cm-nav-tab[data-tab="${tab}"]`);
    if (navBtn) navBtn.classList.add('active');

    const card = document.querySelector(`.cm-card[data-tab="${tab}"]`);
    if (card) card.classList.add('active');

    // Scroll to panel top
    if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });

    if (tab === 'templates') commLoadTemplates();
    if (tab === 'history') commLoadHistory();
    if (tab === 'settings') commLoadSettings();
    if (tab === 'emergency') { commPopulateEmergencyTemplates(); commLoadAllCount(); }
}

document.querySelectorAll('.cm-card[data-tab]').forEach(c => {
    c.addEventListener('click', () => commShowTab(c.getAttribute('data-tab')));
});
document.querySelectorAll('.cm-nav-tab[data-tab]').forEach(b => {
    b.addEventListener('click', () => commShowTab(b.getAttribute('data-tab')));
});

/* ============ EMERGENCY ============ */
function commLoadAllCount() {
    fetch('communication.php?action=get_all_parents_count')
        .then(r => r.json())
        .then(d => {
            document.getElementById('emgCount').textContent = d.count ?? 0;
        });
}
function commPopulateEmergencyTemplates() {
    fetch('communication.php?action=get_templates').then(r => r.json()).then(list => {
        commState.templates = list;
        const sel = document.getElementById('emgTemplate');
        sel.innerHTML = '<option value="">— اختر قالب أو اكتب رسالة مخصصة —</option>' +
            list.filter(t => t.status === 'active' && t.template_type === 'emergency')
                .map(t => `<option value="${t.id}">${escapeHtml(t.name)}</option>`).join('');
    });
}
function commFillEmergencyTemplate() {
    const id = document.getElementById('emgTemplate').value;
    if (!id) return;
    const t = commState.templates.find(t => t.id == id);
    if (t) document.getElementById('emgMessage').value = t.body;
}

/* ============ TEMPLATES ============ */
function commLoadTemplates() {
    fetch('communication.php?action=get_templates').then(r => r.json()).then(list => {
        commState.templates = list;
        const tbody = document.getElementById('templatesBody');

        if (!list.length) {
            tbody.innerHTML = '<tr><td colspan="5"><div class="cm-empty"><i class="fas fa-file-lines"></i><p>لا توجد قوالب بعد</p></div></td></tr>';
            return;
        }

        tbody.innerHTML = list.map(t => `
            <tr>
                <td><strong>${escapeHtml(t.name)}</strong></td>
                <td><span class="cm-badge-type">${escapeHtml(t.template_type)}</span></td>
                <td>
                    <span class="cm-badge-status ${t.status}">
                        <i class="fas ${t.status === 'active' ? 'fa-circle-check' : 'fa-circle-xmark'}"></i>
                        ${t.status === 'active' ? 'نشط' : 'متوقف'}
                    </span>
                </td>
                <td>${escapeHtml(t.created_at || '—')}</td>
                <td style="text-align:center; white-space:nowrap;">
                    <button class="cm-btn cm-btn-ghost cm-btn-icon" title="تعديل" onclick='commEditTemplate(${JSON.stringify(t).replace(/'/g, "&#39;")})'>
                        <i class="fas fa-pen"></i>
                    </button>
                    <button class="cm-btn cm-btn-ghost cm-btn-icon" title="${t.status === 'active' ? 'إيقاف' : 'تفعيل'}" onclick="commToggleTemplate(${t.id}, '${t.status === 'active' ? 'inactive' : 'active'}')">
                        <i class="fas fa-power-off" style="color: ${t.status === 'active' ? '#dc2626' : '#16a34a'};"></i>
                    </button>
                    <button class="cm-btn cm-btn-ghost cm-btn-icon" title="حذف" onclick="commDeleteTemplate(${t.id})">
                        <i class="fas fa-trash" style="color: #dc2626;"></i>
                    </button>
                </td>
            </tr>`).join('');
    }).catch(() => {
        document.getElementById('templatesBody').innerHTML = '<tr><td colspan="5"><div class="cm-empty"><i class="fas fa-triangle-exclamation"></i><p>تعذر تحميل القوالب</p></div></td></tr>';
    });
}

function commOpenTemplateModal() {
    document.getElementById('tplModalTitle').textContent = 'قالب جديد';
    document.getElementById('tplId').value = '';
    document.getElementById('tplType').value = 'general';
    document.getElementById('tplName').value = '';
    document.getElementById('tplBody').value = '';
    document.getElementById('tplStatus').value = 'active';
    commOpenModal('templateModal');
}
function commEditTemplate(t) {
    document.getElementById('tplModalTitle').textContent = 'تعديل القالب';
    document.getElementById('tplId').value = t.id;
    document.getElementById('tplType').value = t.template_type;
    document.getElementById('tplName').value = t.name;
    document.getElementById('tplBody').value = t.body;
    document.getElementById('tplStatus').value = t.status;
    commOpenModal('templateModal');
}
function commSaveTemplate() {
    const name = document.getElementById('tplName').value.trim();
    const body = document.getElementById('tplBody').value.trim();
    if (!name || !body) { alert('يرجى تعبئة الاسم والنص.'); return; }

    const fd = new FormData();
    fd.append('id', document.getElementById('tplId').value);
    fd.append('template_type', document.getElementById('tplType').value);
    fd.append('name', name);
    fd.append('body', body);
    fd.append('status', document.getElementById('tplStatus').value);

    fetch('communication.php?action=save_template', { method: 'POST', body: fd })
        .then(r => r.json()).then(d => {
            if (d.error) { alert(d.error); return; }
            commCloseModal('templateModal');
            commLoadTemplates();
        });
}
function commDeleteTemplate(id) {
    if (!confirm('هل تريد حذف هذا القالب؟')) return;
    const fd = new FormData(); fd.append('id', id);
    fetch('communication.php?action=delete_template', { method: 'POST', body: fd }).then(() => commLoadTemplates());
}
function commToggleTemplate(id, status) {
    const fd = new FormData(); fd.append('id', id); fd.append('status', status);
    fetch('communication.php?action=toggle_template', { method: 'POST', body: fd }).then(() => commLoadTemplates());
}

/* ============ HISTORY ============ */
function commLoadHistory() {
    const q = document.getElementById('histSearch').value;
    const type = document.getElementById('histType').value;
    const tbody = document.getElementById('historyBody');
    tbody.innerHTML = '<tr><td colspan="8"><div class="cm-loading"><i class="fas fa-spinner fa-spin"></i> جاري التحميل...</div></td></tr>';

    fetch(`communication.php?action=get_history&q=${encodeURIComponent(q)}&type=${type}`)
        .then(r => r.json()).then(list => {
            if (!list.length) {
                tbody.innerHTML = '<tr><td colspan="8"><div class="cm-empty"><i class="fas fa-inbox"></i><p>لا يوجد سجل مطابق</p></div></td></tr>';
                return;
            }

            const channelMap = {
                sms: { label: 'SMS', icon: 'fa-comment-sms' },
                in_app: { label: 'داخل التطبيق', icon: 'fa-mobile-screen' },
                both: { label: 'SMS + تطبيق', icon: 'fa-paper-plane' }
            };

            tbody.innerHTML = list.map(h => {
                const ch = channelMap[h.channel] || channelMap.sms;
                return `
                <tr>
                    <td><strong>${escapeHtml(h.recipient_name || '-')}</strong></td>
                    <td dir="ltr" style="text-align:right;">${escapeHtml(h.phone)}</td>
                    <td><span class="cm-badge-type">${escapeHtml(h.message_type)}</span></td>
                    <td><span class="cm-badge-channel"><i class="fas ${ch.icon}"></i> ${ch.label}</span></td>
                    <td>${escapeHtml(h.template_name || '—')}</td>
                    <td>${escapeHtml(h.sent_by_name || '-')}</td>
                    <td>
                        <span class="cm-badge-status ${h.status}">
                            <i class="fas ${h.status === 'success' ? 'fa-circle-check' : 'fa-circle-xmark'}"></i>
                            ${h.status === 'success' ? 'ناجح' : 'فاشل'}
                        </span>
                    </td>
                    <td style="white-space:nowrap;">${escapeHtml(h.created_at)}</td>
                </tr>`;
            }).join('');
        })
        .catch(() => {
            tbody.innerHTML = '<tr><td colspan="8"><div class="cm-empty"><i class="fas fa-triangle-exclamation"></i><p>تعذر تحميل السجل</p></div></td></tr>';
        });
}

/* Auto-load history on filter change */
document.getElementById('histType')?.addEventListener('change', commLoadHistory);
document.getElementById('histSearch')?.addEventListener('keypress', e => {
    if (e.key === 'Enter') commLoadHistory();
});

/* ============ SETTINGS ============ */
function commLoadSettings() {
    fetch('communication.php?action=get_settings').then(r => r.json()).then(s => {
        document.getElementById('setProvider').value = s.provider || 'hormuud';
        document.getElementById('setUrl').value = s.api_url || '';
        document.getElementById('setUsername').value = s.api_username || '';
        document.getElementById('setSender').value = s.sender_name || '';
        document.getElementById('setStatus').value = s.status || 'disabled';
        document.getElementById('setKeyHint').textContent = s.api_key_masked ? ('الحالي: ' + s.api_key_masked) : 'لم يتم تعيين مفتاح بعد';
    });
}

document.getElementById('settingsForm').addEventListener('submit', function(e) {
    e.preventDefault();
    fetch('communication.php?action=save_settings', { method: 'POST', body: new FormData(this) })
        .then(r => r.json()).then(d => {
            if (d.success) {
                showToast('تم حفظ الإعدادات بنجاح', 'success');
                commLoadSettings();
            } else {
                showToast(d.error || 'حدث خطأ', 'error');
            }
        });
});

function commTestSms() {
    const phone = document.getElementById('testPhone').value.trim();
    if (!phone) { alert('يرجى إدخال رقم الهاتف'); return; }

    const resultBox = document.getElementById('testResult');
    resultBox.className = 'cm-test-result show';
    resultBox.innerHTML = '<div class="cm-loading"><i class="fas fa-spinner fa-spin"></i> جاري الإرسال...</div>';

    const fd = new FormData(); fd.append('phone', phone);
    fetch('communication.php?action=test_sms', { method: 'POST', body: fd })
        .then(r => r.json()).then(d => {
            if (d.success) {
                resultBox.className = 'cm-test-result success show';
                resultBox.innerHTML = '<i class="fas fa-circle-check"></i> <strong>نجح الاتصال!</strong><br><small>' + escapeHtml(d.note || '') + '</small>';
            } else {
                resultBox.className = 'cm-test-result error show';
                resultBox.innerHTML = '<i class="fas fa-circle-xmark"></i> <strong>فشل الاتصال</strong><br><small>' + escapeHtml(d.error || d.note || '') + '</small>';
            }
        });
}

/* ============ PREVIEW + SEND (Emergency) ============ */
function commPreview() {
    const message = document.getElementById('emgMessage').value.trim();
    if (!message) { alert('يرجى كتابة نص الرسالة.'); return; }

    const templateId = document.getElementById('emgTemplate').value;
    const templateName = templateId ? (commState.templates.find(t => t.id == templateId)?.name || '') : '';

    commState.pending = { mode: 'emergency', log_type: 'emergency', message, template_id: templateId };

    fetch('communication.php?action=get_all_parents_count').then(r => r.json()).then(d => {
        document.getElementById('pvCount').textContent = d.count + ' ولي أمر';
        document.getElementById('pvTemplate').textContent = templateName || 'بدون قالب';
        document.getElementById('pvMessage').textContent = message;
        document.getElementById('pvSendResult').innerHTML = '';
        commOpenModal('previewModal');
    });
}

function commConfirmSend() {
    if (!commState.pending) return;
    if (!confirm('هل أنت متأكد من إرسال هذه الرسالة؟')) return;

    const p = commState.pending;
    const fd = new FormData();
    fd.append('mode', p.mode);
    fd.append('log_type', p.log_type || p.mode);
    fd.append('parent_ids', JSON.stringify([]));
    fd.append('message', p.message);
    fd.append('template_id', p.template_id || '');
    fd.append('channel', (document.querySelector('input[name="pvChannel"]:checked') || {}).value || 'both');

    const btn = document.getElementById('pvSendBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الإرسال...';
    document.getElementById('pvSendResult').innerHTML = '';

    fetch('communication.php?action=send_message', { method: 'POST', body: fd })
        .then(r => r.json()).then(d => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-paper-plane"></i> تأكيد الإرسال';

            if (d.error) {
                document.getElementById('pvSendResult').innerHTML = `<div class="cm-alert cm-alert-danger"><i class="fas fa-circle-xmark"></i> ${escapeHtml(d.error)}</div>`;
                return;
            }

            document.getElementById('pvSendResult').innerHTML = `
                <div class="cm-alert cm-alert-success">
                    <i class="fas fa-circle-check"></i>
                    <div>
                        <strong>تم الإرسال بنجاح!</strong><br>
                        <small>${d.sent} ناجحة، ${d.failed} فاشلة من أصل ${d.total}</small>
                    </div>
                </div>`;
        })
        .catch(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-paper-plane"></i> تأكيد الإرسال';
            document.getElementById('pvSendResult').innerHTML = '<div class="cm-alert cm-alert-danger"><i class="fas fa-circle-xmark"></i> خطأ في الاتصال</div>';
        });
}

/* ============ TOAST ============ */
function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    toast.style.cssText = `
        position: fixed;
        bottom: 24px;
        right: 24px;
        background: ${type === 'success' ? 'linear-gradient(135deg, #16a34a, #22c55e)' : 'linear-gradient(135deg, #dc2626, #ef4444)'};
        color: #fff;
        padding: 14px 22px;
        border-radius: 12px;
        font-size: 13.5px;
        font-weight: 700;
        box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        z-index: 4000;
        display: flex;
        align-items: center;
        gap: 10px;
        animation: cmSlideUp 0.3s ease;
    `;
    toast.innerHTML = `<i class="fas ${type === 'success' ? 'fa-circle-check' : 'fa-circle-xmark'}"></i> ${escapeHtml(message)}`;
    document.body.appendChild(toast);
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transition = 'opacity 0.3s';
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

/* ============ UTILS ============ */
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/* ============ INIT ============ */
commShowTab('emergency');
</script>
</body>
</html>