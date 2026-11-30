<?php
ini_set('display_errors', '0');
error_reporting(E_ALL);
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_samesite', 'Strict');
session_start();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function json_out(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

set_exception_handler(function ($e) {
    error_log('[CampusAssist auth.php] ' . $e->getMessage());
    json_out(['error' => 'Server error. Please try again.'], 500);
});

require_once __DIR__ . '/db.php';

$action = $_REQUEST['action'] ?? '';

function session_user(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    return ['id' => $_SESSION['user_id'], 'role' => $_SESSION['role'] ?? 'student'];
}
function require_login(): array {
    $u = session_user();
    if (!$u) json_out(['error' => 'Please sign in again.'], 401);
    return $u;
}
function require_advisor(): array {
    $u = require_login();
    if ($u['role'] !== 'advisor') json_out(['error' => 'Department Admin permission required.'], 403);
    return $u;
}
function user_payload(array $user): array {
    return [
        'id'    => $user['user_id'],
        'name'  => $user['full_name'],
        'email' => $user['email'],
        'phone' => $user['phone'] ?? '',
        'role'  => $user['role']
    ];
}
function start_session_for(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['user_id'];
    $_SESSION['role']    = $user['role'];
}

const MAX_LOGIN_ATTEMPTS = 10;
const LOGIN_WINDOW_SECONDS = 900;

function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? 'unknown'; }

function login_locked(PDO $pdo): bool {
    $st = $pdo->prepare("SELECT attempts, strftime('%s', last_attempt) AS ts FROM login_attempts WHERE ip_address = ?");
    $st->execute([client_ip()]);
    $row = $st->fetch();
    if (!$row) return false;
    if (time() - (int)$row['ts'] > LOGIN_WINDOW_SECONDS) {
        $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ?")->execute([client_ip()]);
        return false;
    }
    return (int)$row['attempts'] >= MAX_LOGIN_ATTEMPTS;
}
function login_failed(PDO $pdo): void {
    $pdo->prepare("INSERT INTO login_attempts (ip_address, attempts, last_attempt) VALUES (?, 1, CURRENT_TIMESTAMP)
                   ON CONFLICT(ip_address) DO UPDATE SET attempts = attempts + 1, last_attempt = CURRENT_TIMESTAMP")
        ->execute([client_ip()]);
}
function login_ok(PDO $pdo): void {
    $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ?")->execute([client_ip()]);
}

/* ============================== AUTH ============================== */

if ($action === 'session') {
    $u = session_user();
    if (!$u) json_out(['authenticated' => false]);
    $st = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
    $st->execute([$u['id']]);
    $row = $st->fetch();
    if (!$row) json_out(['authenticated' => false]);
    json_out(['authenticated' => true, 'user' => user_payload($row)]);
}

if ($action === 'login') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $requestedRole = trim($_POST['role'] ?? 'student');

    if (login_locked($pdo)) json_out(['error' => 'Too many failed attempts. Please try again in 15 minutes.'], 429);

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && $user['role'] === $requestedRole && $user['password_hash'] !== '' && password_verify($password, $user['password_hash'])) {
        login_ok($pdo);
        start_session_for($user);
        json_out(['success' => true, 'user' => user_payload($user)]);
    }
    login_failed($pdo);
    json_out(['error' => $requestedRole === 'advisor'
        ? 'Invalid Department Admin credentials.'
        : 'Invalid email or password.']);
}

if ($action === 'register') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = 'student';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_out(['error' => 'Please enter a valid name and email.']);
    }
    if (strlen($password) < 6) {
        json_out(['error' => 'Password must be at least 6 characters.']);
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $user_id = 'usr-' . substr(md5(uniqid('', true)), 0, 8);

    try {
        $pdo->prepare("INSERT INTO users (user_id, full_name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([$user_id, $name, $email, $phone, $hash, $role]);
        json_out(['success' => true, 'message' => 'Account created! You can now log in.']);
    } catch (PDOException $e) {
        json_out(['error' => 'An account with this email already exists.']);
    }
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    json_out(['success' => true]);
}

/* ============================== HARDCODED MAHARASHTRA COLLEGES ============================== */

if ($action === 'get_colleges') {
    require_login();
    $rows = $pdo->query("SELECT * FROM colleges ORDER BY name ASC")->fetchAll();
    json_out(['colleges' => $rows ?: []]);
}

/* ============================== ADMIN ANALYTICS ============================== */

if ($action === 'get_admin_stats') {
    require_advisor();
    $students = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $totalTickets = (int)$pdo->query("SELECT COUNT(*) FROM tickets")->fetchColumn();
    $resolvedTickets = (int)$pdo->query("SELECT COUNT(*) FROM tickets WHERE status = 'Resolved'")->fetchColumn();
    $pendingDocs = (int)$pdo->query("SELECT COUNT(*) FROM documents WHERE status = 'Uploaded'")->fetchColumn();
    $verifiedDocs = (int)$pdo->query("SELECT COUNT(*) FROM documents WHERE status = 'Verified'")->fetchColumn();
    $totalApps = (int)$pdo->query("SELECT COUNT(*) FROM applications")->fetchColumn();
    $totalColleges = (int)$pdo->query("SELECT COUNT(*) FROM colleges")->fetchColumn();

    json_out([
        'students'         => $students,
        'total_tickets'    => $totalTickets,
        'resolved_tickets' => $resolvedTickets,
        'pending_docs'     => $pendingDocs,
        'verified_docs'    => $verifiedDocs,
        'total_apps'       => $totalApps,
        'total_colleges'   => $totalColleges,
    ]);
}

/* ============================== SUPPORT TICKETS ============================== */

if ($action === 'get_tickets') {
    $me = require_login();
    if ($me['role'] === 'advisor') {
        $tickets = $pdo->query("SELECT t.*, u.full_name AS student_name FROM tickets t
                                LEFT JOIN users u ON t.student_id = u.user_id ORDER BY t.created_at DESC")->fetchAll();
    } else {
        $stmt = $pdo->prepare("SELECT * FROM tickets WHERE student_id = ? ORDER BY created_at DESC");
        $stmt->execute([$me['id']]);
        $tickets = $stmt->fetchAll();
    }
    json_out(['tickets' => $tickets ?: []]);
}

if ($action === 'create_ticket') {
    $me = require_login();
    $subject = trim($_POST['subject'] ?? '');
    if ($subject === '') json_out(['error' => 'Inquiry subject cannot be empty.']);
    if (mb_strlen($subject) > 500) $subject = mb_substr($subject, 0, 500);

    $ticket_id = 'TK-' . date('Y') . '-' . random_int(1000, 9999);
    $initial = json_encode([['sender' => 'student', 'text' => $subject, 'time' => date('h:i A')]]);

    try {
        $pdo->prepare("INSERT INTO tickets (id, student_id, subject, status, messages) VALUES (?, ?, ?, 'Pending', ?)")
            ->execute([$ticket_id, $me['id'], $subject, $initial]);
        json_out(['success' => true, 'ticket_id' => $ticket_id]);
    } catch (PDOException $e) {
        json_out(['error' => 'Failed to create ticket.']);
    }
}

if ($action === 'send_ticket_message') {
    $me = require_login();
    $ticket_id = $_POST['ticket_id'] ?? '';
    $message_text = trim($_POST['message'] ?? '');
    if (mb_strlen($message_text) > 2000) $message_text = mb_substr($message_text, 0, 2000);
    $status_update = $_POST['status'] ?? null;

    $stmt = $pdo->prepare("SELECT messages, student_id FROM tickets WHERE id = ?");
    $stmt->execute([$ticket_id]);
    $ticket = $stmt->fetch();

    if (!$ticket || ($me['role'] !== 'advisor' && $ticket['student_id'] !== $me['id'])) {
        json_out(['error' => 'Ticket not found.']);
    }

    $sender = $me['role'] === 'advisor' ? 'advisor' : 'student';
    $messages = json_decode($ticket['messages'] ?: '[]', true) ?: [];
    if ($message_text !== '') {
        $messages[] = ['sender' => $sender, 'text' => $message_text, 'time' => date('h:i A')];
    }

    $allowed = ['Pending', 'In Progress', 'Resolved'];
    if ($sender !== 'advisor' || !in_array($status_update, $allowed, true)) $status_update = null;
    $new_status = $status_update ?: ($sender === 'advisor' ? 'In Progress' : 'Pending');

    $pdo->prepare("UPDATE tickets SET messages = ?, status = ? WHERE id = ?")
        ->execute([json_encode($messages), $new_status, $ticket_id]);
    json_out(['success' => true]);
}

/* ============================== KANBAN APPLICATIONS ============================== */

const APPLICATION_STAGES = ['Shortlisted', 'Applied', 'Document Verification', 'Confirmed'];

if ($action === 'get_applications') {
    $me = require_login();
    $student_id = $me['id'];
    if ($me['role'] === 'advisor' && !empty($_GET['student_id'])) $student_id = $_GET['student_id'];
    $stmt = $pdo->prepare("SELECT * FROM applications WHERE student_id = ? ORDER BY created_at DESC");
    $stmt->execute([$student_id]);
    json_out(['applications' => $stmt->fetchAll() ?: []]);
}

if ($action === 'save_application') {
    $me = require_login();
    $college_name = trim($_POST['college_name'] ?? '');
    $status = trim($_POST['status'] ?? 'Shortlisted');
    $app_id = $_POST['id'] ?? '';
    if ($college_name === '') json_out(['error' => 'College name is required.']);
    if (!in_array($status, APPLICATION_STAGES, true)) $status = 'Shortlisted';
    if (mb_strlen($college_name) > 200) $college_name = mb_substr($college_name, 0, 200);

    try {
        if ($app_id !== '') {
            $own = $pdo->prepare("SELECT student_id FROM applications WHERE id = ?");
            $own->execute([$app_id]);
            $row = $own->fetch();
            if ($row && $row['student_id'] !== $me['id']) json_out(['error' => 'Not allowed.'], 403);
        } else {
            $app_id = 'APP-' . uniqid();
        }
        $pdo->prepare("INSERT INTO applications (id, student_id, college_name, status) VALUES (?, ?, ?, ?)
                       ON CONFLICT(id) DO UPDATE SET status = excluded.status")
            ->execute([$app_id, $me['id'], $college_name, $status]);
        json_out(['success' => true]);
    } catch (PDOException $e) {
        json_out(['error' => 'Failed to save application.']);
    }
}

if ($action === 'delete_application') {
    $me = require_login();
    $pdo->prepare("DELETE FROM applications WHERE id = ? AND student_id = ?")
        ->execute([$_POST['id'] ?? '', $me['id']]);
    json_out(['success' => true]);
}

/* ============================== DOCUMENT VERIFICATION VAULT ============================== */

const DOC_MAX_BYTES = 5 * 1024 * 1024;
const DOC_ALLOWED = [
    'pdf'  => ['application/pdf'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
];

function doc_catalog(): array {
    return [
        'ssc_marksheet'         => ['10th (SSC) Marksheet', 1],
        'hsc_marksheet'         => ['12th (HSC) Marksheet', 1],
        'entrance_scorecard'    => ['MHT-CET / JEE Main / NEET Scorecard', 1],
        'leaving_certificate'   => ['School Leaving Certificate', 1],
        'domicile'              => ['Domicile / Nationality Certificate', 1],
        'aadhaar'               => ['Government Photo ID', 1],
        'passport_photo'        => ['Passport-size Photograph', 1],
        'caste_certificate'     => ['Caste Certificate', 0],
        'caste_validity'        => ['Caste Validity Certificate', 0],
        'ncl_certificate'       => ['Non-Creamy Layer Certificate', 0],
        'ews_certificate'       => ['EWS Certificate', 0],
        'income_certificate'    => ['Income Certificate', 0],
        'gap_certificate'       => ['Gap Certificate', 0],
        'migration_certificate' => ['Migration Certificate', 0],
    ];
}

function ensure_doc_rows(PDO $pdo, string $student_id): void {
    $ins = $pdo->prepare("INSERT OR IGNORE INTO documents (id, student_id, doc_type, label, is_required)
                          VALUES (?, ?, ?, ?, ?)");
    foreach (doc_catalog() as $type => [$label, $req]) {
        $ins->execute(['DOC-' . bin2hex(random_bytes(6)), $student_id, $type, $label, $req]);
    }
}

function doc_public(array $d): array {
    unset($d['stored_name']);
    $d['is_required'] = (int)$d['is_required'];
    $d['has_file'] = !empty($d['original_name']);
    return $d;
}

function doc_summary(PDO $pdo, string $student_id): array {
    $st = $pdo->prepare("SELECT status, is_required, COUNT(*) c FROM documents WHERE student_id = ? GROUP BY status, is_required");
    $st->execute([$student_id]);
    $s = ['required_total' => 0, 'required_verified' => 0, 'pending' => 0, 'uploaded' => 0, 'verified' => 0, 'rejected' => 0, 'all_required_verified' => false];
    foreach ($st->fetchAll() as $r) {
        $c = (int)$r['c'];
        if ($r['is_required']) {
            $s['required_total'] += $c;
            if ($r['status'] === 'Verified') $s['required_verified'] += $c;
        }
        $key = strtolower($r['status']);
        if (isset($s[$key])) $s[$key] += $c;
    }
    $s['all_required_verified'] = $s['required_total'] > 0 && $s['required_total'] === $s['required_verified'];
    return $s;
}

function doc_dir(string $student_id): string {
    $safe = preg_replace('/[^A-Za-z0-9_-]/', '', $student_id);
    $dir = __DIR__ . '/uploads/documents/' . $safe;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('Cannot create upload directory');
    return $dir;
}

function load_doc(PDO $pdo, string $id): ?array {
    $st = $pdo->prepare("SELECT * FROM documents WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function can_access_doc(array $me, array $doc): bool {
    return $me['role'] === 'advisor' || $doc['student_id'] === $me['id'];
}
function remove_stored_file(array $doc): void {
    if (!empty($doc['stored_name'])) {
        $path = doc_dir($doc['student_id']) . '/' . basename($doc['stored_name']);
        if (is_file($path)) @unlink($path);
    }
}

if ($action === 'get_documents') {
    $me = require_login();

    if ($me['role'] === 'advisor' && !empty($_GET['queue'])) {
        $rows = $pdo->query("SELECT d.*, u.full_name AS student_name, u.email AS student_email
                             FROM documents d LEFT JOIN users u ON u.user_id = d.student_id
                             WHERE d.status != 'Pending' ORDER BY (d.status = 'Uploaded') DESC, d.uploaded_at DESC")->fetchAll();
        json_out(['documents' => array_map('doc_public', $rows)]);
    }

    $student_id = $me['id'];
    if ($me['role'] === 'advisor') {
        $student_id = trim($_GET['student_id'] ?? '');
        if ($student_id === '') json_out(['error' => 'student_id is required.']);
    }
    ensure_doc_rows($pdo, $student_id);

    $st = $pdo->prepare("SELECT * FROM documents WHERE student_id = ? ORDER BY is_required DESC, rowid ASC");
    $st->execute([$student_id]);
    json_out([
        'documents' => array_map('doc_public', $st->fetchAll()),
        'summary'   => doc_summary($pdo, $student_id),
        'max_bytes' => DOC_MAX_BYTES,
        'allowed'   => array_keys(DOC_ALLOWED),
    ]);
}

if ($action === 'upload_document') {
    $me = require_login();
    if ($me['role'] === 'advisor') json_out(['error' => 'Only students can upload documents.'], 403);

    $doc_type = trim($_POST['doc_type'] ?? '');
    $catalog = doc_catalog();
    if (!isset($catalog[$doc_type])) json_out(['error' => 'Unknown document type.']);

    if (empty($_FILES['file']) || !is_array($_FILES['file'])) json_out(['error' => 'No file received.']);
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $msg = in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'File is too large (max 5 MB).' : 'Upload failed. Please try again.';
        json_out(['error' => $msg]);
    }
    if ($f['size'] <= 0 || $f['size'] > DOC_MAX_BYTES) json_out(['error' => 'File must be between 1 byte and 5 MB.']);
    if (!is_uploaded_file($f['tmp_name'])) json_out(['error' => 'Invalid upload.']);

    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!isset(DOC_ALLOWED[$ext])) json_out(['error' => 'Only PDF, JPG or PNG files are allowed.']);

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($f['tmp_name']);
    if (!in_array($mime, DOC_ALLOWED[$ext], true)) json_out(['error' => 'File content does not match its extension.']);

    ensure_doc_rows($pdo, $me['id']);
    $st = $pdo->prepare("SELECT * FROM documents WHERE student_id = ? AND doc_type = ?");
    $st->execute([$me['id'], $doc_type]);
    $doc = $st->fetch();
    if (!$doc) json_out(['error' => 'Document slot not found.']);
    if ($doc['status'] === 'Verified') json_out(['error' => 'This document is already verified and locked.']);

    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = doc_dir($me['id']) . '/' . $stored;
    if (!move_uploaded_file($f['tmp_name'], $dest)) json_out(['error' => 'Could not save the file.'], 500);

    try {
        $pdo->prepare("UPDATE documents SET status = 'Uploaded', original_name = ?, stored_name = ?, mime_type = ?, file_size = ?,
                       advisor_remarks = '', reviewed_by = NULL, reviewed_at = NULL, uploaded_at = CURRENT_TIMESTAMP WHERE id = ?")
            ->execute([mb_substr(basename($f['name']), 0, 200), $stored, $mime, (int)$f['size'], $doc['id']]);
    } catch (Throwable $e) {
        @unlink($dest);
        throw $e;
    }
    remove_stored_file($doc);

    json_out(['success' => true, 'document' => doc_public(load_doc($pdo, $doc['id'])), 'summary' => doc_summary($pdo, $me['id'])]);
}

if ($action === 'download_document') {
    $me = require_login();
    $doc = load_doc($pdo, $_GET['id'] ?? '');
    if (!$doc || !can_access_doc($me, $doc) || empty($doc['stored_name'])) json_out(['error' => 'Document not found.'], 404);

    $path = doc_dir($doc['student_id']) . '/' . basename($doc['stored_name']);
    if (!is_file($path)) json_out(['error' => 'File is missing on the server.'], 404);

    $disp = !empty($_GET['download']) ? 'attachment' : 'inline';
    $fname = preg_replace('/[^A-Za-z0-9._ -]/', '_', $doc['original_name'] ?: 'document');
    header('Content-Type: ' . $doc['mime_type']);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . $disp . '; filename="' . $fname . '"');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

if ($action === 'review_document') {
    $me = require_advisor();
    $doc = load_doc($pdo, $_POST['id'] ?? '');
    if (!$doc) json_out(['error' => 'Document not found.'], 404);

    $status = trim($_POST['status'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    if (!in_array($status, ['Verified', 'Rejected'], true)) json_out(['error' => 'Status must be Verified or Rejected.']);
    if ($doc['status'] === 'Pending' || empty($doc['stored_name'])) json_out(['error' => 'No file has been uploaded yet.']);
    if ($status === 'Rejected' && $remarks === '') json_out(['error' => 'Please provide a reason for rejection.']);
    if (mb_strlen($remarks) > 500) $remarks = mb_substr($remarks, 0, 500);

    $pdo->prepare("UPDATE documents SET status = ?, advisor_remarks = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP WHERE id = ?")
        ->execute([$status, $remarks, $me['id'], $doc['id']]);

    json_out(['success' => true, 'document' => doc_public(load_doc($pdo, $doc['id'])), 'summary' => doc_summary($pdo, $doc['student_id'])]);
}

if ($action === 'delete_document') {
    $me = require_login();
    $doc = load_doc($pdo, $_POST['id'] ?? '');
    if (!$doc || $doc['student_id'] !== $me['id']) json_out(['error' => 'Document not found.'], 404);
    if ($doc['status'] === 'Verified') json_out(['error' => 'Verified documents cannot be deleted.']);

    remove_stored_file($doc);
    $pdo->prepare("UPDATE documents SET status = 'Pending', original_name = NULL, stored_name = NULL, mime_type = NULL,
                   file_size = NULL, advisor_remarks = '', reviewed_by = NULL, reviewed_at = NULL, uploaded_at = NULL WHERE id = ?")
        ->execute([$doc['id']]);

    json_out(['success' => true, 'document' => doc_public(load_doc($pdo, $doc['id'])), 'summary' => doc_summary($pdo, $me['id'])]);
}

json_out(['error' => 'Invalid action.']);
