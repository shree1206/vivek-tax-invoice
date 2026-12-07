<?php
require_once __DIR__ . '/../includes/auth.php';
requireApiLogin();
require_once __DIR__ . '/../includes/functions.php';
try {
    $d = jsonInput();
    foreach (['business_name', 'address', 'gstin', 'phone', 'invoice_prefix'] as $k)
        if (trim($d[$k] ?? '') === '')
            throw new RuntimeException('Please complete all required company settings.');
    $gstin = strtoupper(trim($d['gstin']));
    if (!preg_match('/^[0-9A-Z]{15}$/', $gstin))
        throw new RuntimeException('GSTIN must contain 15 alphanumeric characters.');
    $s = $pdo->prepare('UPDATE company_settings SET business_name=?,address=?,gstin=?,phone=?,dealer_line=?,state_code=?,invoice_prefix=?,public_base_url=? WHERE id=1');
    $s->execute([trim($d['business_name']), trim($d['address']), $gstin, trim($d['phone']), trim($d['dealer_line'] ?? ''), trim($d['state_code'] ?? '09'), strtoupper(trim($d['invoice_prefix'])), rtrim(trim($d['public_base_url'] ?? ''), '/')]);
    jsonOut(['success' => true, 'message' => 'Company settings updated.']);
} catch (Throwable $e) {
    jsonOut(['success' => false, 'message' => $e->getMessage()], 400);
}
