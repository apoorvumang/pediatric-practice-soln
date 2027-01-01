"""Private read-only practice feedback. Run on the configured PPS cloud machine."""
import argparse
import ast
import json
from pathlib import Path
import subprocess
import sys

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--attachment', type=int, help='Write one open report attachment to stdout')
args = parser.parse_args()
if args.attachment is not None and (args.attachment < 1 or sys.stdout.isatty()):
    parser.error('Use a positive ID and redirect to a private file outside the repository')

# Reuse only the pinned SSH connection from the provisioned cloud helper.
# Never launch the browser worker or run code from a report.
helper = Path('/workspace/pps-dev/browser.py')
transport = next(ast.literal_eval(node.value) for node in ast.parse(helper.read_text()).body
                 if isinstance(node, ast.Assign) and getattr(node.targets[0], 'id', '') == 'transport')
connection, separator, _ = transport.partition('\npractice_ssh "systemd-run')
if not separator or 'StrictHostKeyChecking=yes' not in connection:
    sys.exit('PPS connection helper changed. Check the cloud configuration.')

query = r"""<?php
define('INCLUDE_CHECK', true);
require 'connect.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$id = ATTACHMENT_ID;
foreach ($link_root->query('SELECT DISTINCT db, db_user, db_pass FROM doctors') as $practice) {
    // Pin the configured practice. Never search other practices for reports.
    if (substr(hash('sha256', $practice['db']), 0, 16) !== '923a054fae3df892') continue;
    $db = new mysqli($db_host, $practice['db_user'], $practice['db_pass'], $practice['db']);
    $db->set_charset('utf8mb4');
    $db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
    if ($id) {
        $stmt = $db->prepare("SELECT attachment FROM staff_feedback WHERE id=? AND status <> 'Fixed'");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $file = $stmt->get_result()->fetch_row()[0] ?? null;
        if (!$file) exit(2);
        echo $file;
    } else {
        $rows = $db->query("SELECT id, status, category, description, page, screen, extension, created
            FROM staff_feedback WHERE status <> 'Fixed' ORDER BY id");
        echo json_encode($rows->fetch_all(MYSQLI_ASSOC), JSON_THROW_ON_ERROR);
    }
    exit(0);
}
exit(3);
"""
result = subprocess.run(['bash', '-ec', connection + '''
practice_ssh 'cd /var/www/drmahima.com && php -d display_errors=0 -d log_errors=0'
'''], input=query.replace('ATTACHMENT_ID', str(args.attachment or 0)).encode(),
                        stdout=subprocess.PIPE, timeout=45)
if result.returncode or not result.stdout:
    sys.exit('Feedback unavailable. Check the PPS cloud connection, board and attachment ID.')
if args.attachment:
    sys.stdout.buffer.write(result.stdout)
else:
    print(json.dumps(json.loads(result.stdout), indent=2))
