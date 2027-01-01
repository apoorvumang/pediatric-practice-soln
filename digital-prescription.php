<?php
define('INCLUDE_CHECK', true);
require 'patient-document-context.php';
require_once 'clinic-letterhead.php';

if (!$link->query("SHOW TABLES LIKE 'digital\\_prescriptions'")->num_rows) {
    $link->query("CREATE TABLE IF NOT EXISTS digital_prescriptions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, p_id INT UNSIGNED NOT NULL,
        issued DATETIME NOT NULL, author VARCHAR(100) NOT NULL, snapshot TEXT NOT NULL,
        review_key CHAR(64) UNIQUE NOT NULL, INDEX (p_id,issued)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
$url = 'digital-prescription.php?id='.$patientId;
$sections = [
    'assessment'=>'Clinical notes and diagnosis',
    'allergies'=>'Allergies and precautions',
    'medicines'=>'Medicines and instructions',
    'advice'=>'Advice and investigations',
    'followup'=>'Follow-up',
];
$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['action'] ?? '') : 'new';
$today = date('Y-m-d');
$rx = null;
if ($action === 'save') {
    $snapshot = (string)($_POST['snapshot'] ?? '');
    $key = hash_hmac('sha256', $patientId.'|'.$snapshot, $secret);
    if (!hash_equals($key, (string)($_POST['review'] ?? ''))) {
        documentError(400, 'Review this prescription again before saving.');
    }
    $rx = json_decode($snapshot, true, 32, JSON_THROW_ON_ERROR);
    if ($rx['date'] !== $today || $rx['name'] !== $patient['name'] || $rx['dob'] !== $patient['dob']) {
        documentError(409, 'The date or patient changed. Start a new review.');
    }
    documentQuery('INSERT INTO digital_prescriptions (p_id,issued,author,snapshot,review_key) VALUES (?,?,?,?,?)
        ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)', $patientId, date('Y-m-d H:i:s'), $_SESSION['username'], $snapshot, $key);
    header('Location: '.$url.'&rx='.$link->insert_id, true, 303);
    exit;
}
if (isset($_GET['rx'])) {
    $id = filter_input(INPUT_GET, 'rx', FILTER_VALIDATE_INT);
    $record = documentQuery('SELECT snapshot FROM digital_prescriptions WHERE p_id=? AND id=?', $patientId, $id)->fetch_assoc();
    if (!$record) {
        documentError(404, 'Prescription not found.');
    }
    $rx = json_decode($record['snapshot'], true, 32, JSON_THROW_ON_ERROR);
    $action = 'view';
} else {
    $visit = documentQuery('SELECT date,height,weight FROM notes WHERE p_id=? AND date<=?
        AND (height>0 OR weight>0) ORDER BY date DESC,id DESC LIMIT 1', $patientId, $today)->fetch_assoc();
    $dob = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$patient['dob']);
    $age = 'Unknown';
    if ($dob && $dob->format('Y-m-d') === $patient['dob'] && $patient['dob'] <= $today) {
        $diff = $dob->diff(new DateTimeImmutable($today));
        $age = ($diff->y ? $diff->y.' y ' : '').$diff->m.' mo'.($diff->y ? '' : ' '.$diff->d.' d');
    }
    $rx = ['name'=>$patient['name'], 'dob'=>$patient['dob'], 'phone'=>$patient['phone'],
        'age'=>$age, 'date'=>$today, 'doctor'=>$dr_name ?: $_SESSION['name'], 'nonce'=>bin2hex(random_bytes(16))];
    foreach (['height','weight'] as $field) {
        $value = $action === 'new' ? ($visit[$field] ?? '') : ($_POST[$field] ?? '');
        if ($action === 'new' && (float)$value <= 0) $value = '';
        if ($value !== '' && (!is_numeric($value) || $value <= 0 || $value > 1000)) {
            documentError(400, 'Check height and weight.');
        }
        $rx[$field] = (string)$value;
    }
    foreach ($sections as $field=>$label) {
        $value = trim((string)($_POST[$field] ?? ''));
        if (strlen($value)>8000 || ($field === 'medicines' && $action === 'review' && $value === '')) {
            documentError(400, 'Enter medicine instructions and keep each section within 8,000 bytes.');
        }
        $rx[$field] = $value;
    }
}
?>
<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Prescription</title>
<link rel="stylesheet" href="css/patient-documents.css">
<script defer src="js/digital-prescription.js"></script>
<main>
<nav><a href="edit-sched.php?id=<?= $patientId ?>">← Patient information</a>
<?php if ($action === 'view') { ?>
 · <a href="<?= $url ?>">New prescription</a> <button id="print">Print or save PDF</button>
<?php } ?></nav>
<?php if (in_array($action, ['review','view'], true)) { ?>
<?php if ($action === 'review') { ?><h2>Review before saving</h2><p>Check the patient, measurements, allergies and every medicine. Saved prescriptions cannot be edited.</p><?php } ?>
<article class="sheet">
<header>
<?php foreach (clinicLetterhead() as $column) { ?>
<div><strong><?= documentEscape($column[0]) ?></strong><br><?= implode('<br>', array_map('documentEscape', array_slice($column,1))) ?></div>
<?php } ?>
</header>
<h1>Prescription <?= $action === 'review' ? '· Draft' : '#'.(int)$id ?></h1>
<p><strong><?= documentEscape($rx['name']) ?></strong> · ID <?= $patientId ?> · <?= documentEscape($rx['age']) ?><?= $rx['phone'] ? ' · '.documentEscape($rx['phone']) : '' ?><br>
<?= date('j M Y', strtotime($rx['date'])) ?>
<?php foreach (['height'=>'cm','weight'=>'kg'] as $field=>$unit) {
    if ($rx[$field] !== '') { ?> · <?= documentEscape($rx[$field]).' '.$unit ?><?php }
} ?></p>
<?php foreach ($sections as $field=>$label) {
    if ($rx[$field] !== '') { ?>
<h2><?= $label ?></h2>
<div class="instructions"><?= documentEscape($rx[$field]) ?></div>
<?php }
} ?>
<footer>____________________________<br><?= documentEscape($rx['doctor']) ?> · Prescriber's signature</footer>
</article>
<?php if ($action === 'review') {
    $snapshot = json_encode($rx, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
?>
<form method="post" action="<?= $url ?>">
<input type="hidden" name="token" value="<?= $token ?>">
<input type="hidden" name="snapshot" value="<?= documentEscape($snapshot) ?>">
<input type="hidden" name="review" value="<?= hash_hmac('sha256', $patientId.'|'.$snapshot, $secret) ?>">
<?php foreach (array_merge(['height','weight'], array_keys($sections)) as $field) { ?>
<textarea hidden name="<?= $field ?>"><?= documentEscape($rx[$field]) ?></textarea>
<?php } ?>
<button name="action" value="edit">Edit draft</button>
<button name="action" value="save">Confirm and save</button>
</form>
<?php } ?>
<?php } else { ?>
<h1>Digital prescription</h1>
<p><strong><?= documentEscape($rx['name']) ?></strong> · ID <?= $patientId ?> · <?= documentEscape($rx['age']) ?><?= $rx['phone'] ? ' · '.documentEscape($rx['phone']) : '' ?> · <?= date('j M Y') ?></p>
<form method="post" action="<?= $url ?>">
<input type="hidden" name="token" value="<?= $token ?>">
<p><?= $visit ? 'Last measurements from '.date('j M Y', strtotime($visit['date'])).'. Verify or clear before prescribing.' : 'Enter current measurements if available.' ?></p>
<div class="measures">
<?php foreach (['height'=>'Height (cm)','weight'=>'Weight (kg)'] as $field=>$label) { ?>
<label><?= $label ?><input type="number" min="0.001" max="1000" step="any" name="<?= $field ?>" value="<?= documentEscape($rx[$field]) ?>"></label>
<?php } ?>
</div>
<?php foreach ($sections as $field=>$label) { ?>
<label><?= $label ?>
<textarea name="<?= $field ?>" maxlength="2000" <?= $field === 'medicines' ? 'required rows="5" placeholder="One per line: medicine, strength, dose, route, frequency and duration"' : 'rows="2"' ?>><?= documentEscape($rx[$field]) ?></textarea></label>
<?php } ?>
<button name="action" value="review">Review prescription</button>
</form>
<h2>Saved prescriptions</h2>
<?php
$history = documentQuery('SELECT id,issued FROM digital_prescriptions WHERE p_id=? ORDER BY issued DESC,id DESC', $patientId);
if (!$history->num_rows) { ?><p>No saved prescriptions yet.</p><?php }
foreach ($history as $row) { ?>
<p><a href="<?= $url ?>&amp;rx=<?= (int)$row['id'] ?>">#<?= (int)$row['id'] ?> · <?= date('j M Y, g:i a', strtotime($row['issued'])) ?></a></p>
<?php }
} ?>
</main></html>
