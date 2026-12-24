<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
require_once __DIR__ . '/includes/functions.php';

$co = company($pdo);

if (empty($_SESSION['database_backup_csrf'])) {
    $_SESSION['database_backup_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['database_backup_csrf'];
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Database Backup | <?= h($co['business_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .backup-panel {
            max-width: 760px;
        }

        .backup-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
            margin-top: 18px;
        }

        .backup-note {
            padding: 14px 16px;
            border: 1px solid #dfe4ed;
            border-radius: 10px;
            background: #f8fafc;
            margin-top: 18px;
        }

        .backup-note p:last-child {
            margin-bottom: 0;
        }

        .backup-status {
            margin-top: 14px;
        }
    </style>
</head>

<body>
    <header class="topbar">
        <a class="brand-mark" href="index.php">VE</a>
        <div><strong><?= h($co['business_name']) ?></strong><span>Database backup</span></div>
        <nav class="top-actions nav-links">
            <a class="btn btn-light" href="settings.php">Settings</a>
            <a class="btn btn-light" href="index.php">Home</a>
        </nav>
    </header>
    <main class="container">
        <section class="page-heading">
            <div>
                <p class="eyebrow">SYSTEM MAINTENANCE</p>
                <h1>Database backup</h1>
                <p class="muted">Download a copy of your billing and inventory database.</p>
            </div>
        </section>

        <section class="panel backup-panel">
            <div class="panel-title">
                <div><span class="step">01</span>
                    <h2>Create SQL backup</h2>
                </div>
            </div>
            <p>The backup contains the database table structures and records, including invoices, invoice items, customers, products, purchases, payments, quotations and application settings.</p>
            <form method="post" action="api/download_database_backup.php">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <div class="backup-actions">
                    <button class="btn btn-primary" type="submit">Download database backup</button>
                    <a class="btn btn-light" href="settings.php">Back to settings</a>
                </div>
            </form>

            <div class="backup-note">
                <strong>Important backup guidance</strong>
                <p>Save the downloaded <code>.sql</code> file somewhere separate from your computer/server, such as an encrypted external drive or secure cloud storage.</p>
                <p>To restore it, create/select the intended MySQL database in phpMyAdmin and import the SQL file. Importing a backup can overwrite or conflict with existing data, so do not import it into a live database without first taking another backup.</p>
                <p class="muted">The backup is generated when you click the button. No backup file is retained on the web server.</p>
            </div>
        </section>
    </main>
</body>

</html>