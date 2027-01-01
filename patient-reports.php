<?php
define('INCLUDE_CHECK', true);
require 'patient-document-context.php';

function reportStorage()
{
    require_once __DIR__.'/vendor/autoload.php';
    Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
    return new Aws\S3\S3Client([
        'version'=>'latest', 'region'=>'blr1', 'endpoint'=>'https://blr1.digitaloceanspaces.com',
        'credentials'=>[
            'key'=>$_ENV['AWS_ACCESS_KEY_ID'] ?? getenv('AWS_ACCESS_KEY_ID'),
            'secret'=>$_ENV['AWS_SECRET_ACCESS_KEY'] ?? getenv('AWS_SECRET_ACCESS_KEY'),
        ],
    ]);
}

if (!$link->query("SHOW TABLES LIKE 'patient\\_reports'")->num_rows) {
    $link->query("CREATE TABLE IF NOT EXISTS patient_reports (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, p_id INT UNSIGNED NOT NULL,
        title VARCHAR(160) NOT NULL, object_key VARCHAR(160) NOT NULL,
        mime VARCHAR(32) NOT NULL, added DATETIME NOT NULL, INDEX (p_id, added)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
$formUrl = 'patient-reports.php?id='.$patientId;
$types = ['application/pdf'=>'pdf', 'image/png'=>'png', 'image/jpeg'=>'jpg', 'image/webp'=>'webp'];
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$reportId = $post ? ($_POST['delete'] ?? null) : ($_GET['view'] ?? null);
if ($reportId !== null) {
    if (!ctype_digit((string)$reportId)) {
        documentError(400, 'Invalid report.');
    }
    $report = documentQuery('SELECT object_key, mime FROM patient_reports WHERE p_id=? AND id=?',
        $patientId, $reportId)->fetch_assoc();
    if (!$report || !isset($types[$report['mime']])) {
        documentError(404, 'Report unavailable.');
    }
    $object = ['Bucket'=>'drmahima', 'Key'=>$report['object_key']];
    if (!$post) {
        $response = reportStorage()->getObject($object);
        header('Content-Type: '.$report['mime']);
        header('Content-Disposition: inline; filename="report-'.$reportId.'.'.$types[$report['mime']].'"');
        echo $response['Body'];
        exit;
    }
    reportStorage()->deleteObject($object);
    documentQuery('DELETE FROM patient_reports WHERE p_id=? AND id=?', $patientId, $reportId);
} elseif ($post) {
    $title = trim((string)($_POST['title'] ?? ''));
    $file = $_FILES['report'] ?? [];
    if (!$title || strlen($title)>160 || ($file['error'] ?? -1)!==UPLOAD_ERR_OK
        || !is_uploaded_file($file['tmp_name']) || $file['size']>10*1024*1024) {
        documentError(400, 'Enter a short title and choose a file within the server upload limit (maximum 10 MB).');
    }
    $path = $file['tmp_name'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if (!isset($types[$mime]) || ($mime === 'application/pdf'
        ? file_get_contents($path, false, null, 0, 5) !== '%PDF-'
        : (getimagesize($path)['mime'] ?? '') !== $mime)) {
        documentError(400, 'Choose a PDF, JPEG, PNG or WebP report.');
    }
    $object = ['Bucket'=>'drmahima', 'Key'=>'patient-reports/'.bin2hex(random_bytes(32))];
    $storage = reportStorage();
    $storage->putObject($object + ['ACL'=>'private', 'SourceFile'=>$path, 'ContentType'=>$mime]);
    try {
        documentQuery('INSERT INTO patient_reports (p_id,title,object_key,mime,added) VALUES (?,?,?,?,?)',
            $patientId, $title, $object['Key'], $mime, date('Y-m-d H:i:s'));
    } catch (Throwable $error) {
        $storage->deleteObject($object);
        throw $error;
    }
}
if ($post) {
    header('Location: '.$formUrl, true, 303);
    exit;
}
$reports = documentQuery('SELECT id,title,mime,added FROM patient_reports WHERE p_id=? ORDER BY added DESC,id DESC', $patientId);
?>
<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Patient reports</title>
<link rel="stylesheet" href="css/patient-documents.css">
<script defer src="js/patient-reports.js"></script>
<main>
<a href="edit-sched.php?id=<?= $patientId ?>">← Patient information</a>
<h1>Patient reports</h1>
<p><?= documentEscape($patient['name']) ?> · ID <?= $patientId ?></p>
<form method="post" enctype="multipart/form-data" action="<?= $formUrl ?>">
<input type="hidden" name="token" value="<?= $token ?>">
<label>Report title<input required maxlength="160" name="title" placeholder="e.g. Blood count"></label>
<label>PDF or image · up to 10 MB (server limit <?= documentEscape(ini_get('upload_max_filesize')) ?>)
<input required type="file" name="report" accept="application/pdf,image/jpeg,image/png,image/webp"></label>
<button>Upload report</button>
</form>
<h2>Saved reports · <?= $reports->num_rows ?></h2>
<?php if (!$reports->num_rows) { ?><p>No reports uploaded yet.</p><?php } ?>
<?php foreach ($reports as $report) { ?>
<article>
<strong><?= documentEscape($report['title']) ?></strong>
<p><?= date('j M Y, g:i a', strtotime($report['added'])) ?> · <?= strtoupper($types[$report['mime']]) ?></p>
<a target="_blank" rel="noopener" href="<?= $formUrl ?>&amp;view=<?= (int)$report['id'] ?>">Preview in new tab ↗</a>
<form class="delete" method="post" action="<?= $formUrl ?>">
<input type="hidden" name="token" value="<?= $token ?>">
<button name="delete" value="<?= (int)$report['id'] ?>">Delete</button>
</form>
</article>
<?php } ?>
</main></html>
