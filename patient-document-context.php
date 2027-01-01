<?php
if (!defined('INCLUDE_CHECK')) {
    http_response_code(403);
    exit;
}
require 'connect.php';
require 'header_db_link.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'");

function documentError($code, $message)
{
    http_response_code($code);
    exit($message);
}

function documentEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function documentQuery($sql, ...$values)
{
    global $link;
    $stmt = $link->prepare($sql);
    if ($values) {
        $stmt->bind_param(str_repeat('s', count($values)), ...$values);
    }
    $stmt->execute();
    return $stmt->get_result();
}

if (isset($_SESSION['patient_id']) || empty($_SESSION['name']) || empty($_SESSION['username'])
    || ($_SESSION['type'] ?? '') !== 'doctor' || empty($link)) {
    documentError(403, 'Doctor login required.');
}
set_exception_handler(function ($error) {
    documentError(500, 'Could not complete the request. Please check your records before retrying.');
});
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$link->set_charset('utf8mb4');
$patientId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!$patientId) {
    documentError(400, 'Invalid patient.');
}
$patient = documentQuery('SELECT id, name, dob, phone FROM patients WHERE id=?', $patientId)->fetch_assoc();
if (!$patient) {
    documentError(404, 'Patient not found.');
}
$secret = $_SESSION['document_secret'] ??= bin2hex(random_bytes(32));
$token = hash_hmac('sha256', $_SERVER['SCRIPT_NAME'].'/'.$patientId, $secret);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($token, (string)($_POST['token'] ?? ''))) {
    documentError(403, 'Refresh the page and try again. Check the upload size.');
}
date_default_timezone_set('Asia/Kolkata');
