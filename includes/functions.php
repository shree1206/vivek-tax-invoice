<?php
require_once __DIR__ . '/../config/database.php';
function h($v): string
{
  return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}
function money($v): string
{
  return number_format((float) $v, 2, '.', ',');
}
function company(PDO $pdo): array
{
  return $pdo->query('SELECT * FROM company_settings WHERE id=1')->fetch() ?: ['business_name' => 'VIVEK ENTERPRISES', 'address' => '27 Kaithal Gate, Chandausi (Sambhal)', 'gstin' => '09ABXPC8485D1Z3', 'phone' => '8630362448', 'dealer_line' => 'Authorised Exclusive Dealers : Triveni Almirah', 'state_code' => '09', 'invoice_prefix' => 'VE', 'financial_year_format' => 'FY', 'public_base_url' => ''];
}
function nextBillNo(PDO $pdo): string
{
  $fyStart = (int) date('n') >= 4 ? (int) date('Y') : (int) date('Y') - 1;
  $fy = $fyStart . '-' . substr((string) ($fyStart + 1), -2);
  $pdo->beginTransaction();
  try {
    $pdo->query("INSERT IGNORE INTO invoice_sequences (id, last_number) VALUES (1,0)");
    $pdo->query('SELECT last_number FROM invoice_sequences WHERE id=1 FOR UPDATE');
    $pdo->exec('UPDATE invoice_sequences SET last_number=last_number+1 WHERE id=1');
    $n = (int) $pdo->query('SELECT last_number FROM invoice_sequences WHERE id=1')->fetchColumn();
    $pdo->commit();
  } catch (Throwable $e) {
    if ($pdo->inTransaction())
      $pdo->rollBack();
    throw $e;
  }
  $c = company($pdo);
  return $c['invoice_prefix'] . '/' . $fy . '/' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
}
function calculateInvoice(array $items, float $rate, string $mode, string $rounding, string $taxType = 'intra'): array
{
  $subtotal = 0;
  foreach ($items as $it)
    $subtotal += (float) $it['qty'] * (float) $it['rate'];
  $subtotal = round($subtotal, 2);
  $taxable = ($mode === 'inclusive' && $rate > 0) ? $subtotal / (1 + $rate / 100) : $subtotal;
  $taxTotal = ($mode === 'inclusive') ? $subtotal - $taxable : $taxable * $rate / 100;
  $round = function ($v) use ($rounding) {
    return $rounding === 'up' ? ceil($v - 1e-8) : ($rounding === 'nearest' ? round($v, 0, PHP_ROUND_HALF_UP) : round($v, 2));
  };
  $cgst = $sgst = $igst = 0;
  if ($taxType === 'inter')
    $igst = $round($taxTotal);
  else {
    $cgst = $round($taxTotal / 2);
    $sgst = $round($taxTotal / 2);
  }
  $grand = ($mode === 'inclusive') ? $subtotal : ($subtotal + $cgst + $sgst + $igst);
  return ['subtotal' => $subtotal, 'taxable' => round($taxable, 2), 'cgst' => $cgst, 'sgst' => $sgst, 'igst' => $igst, 'grand' => round($grand, 2), 'tax_total' => round($taxTotal, 2)];
}

function calculateInvoiceForQuotation(
  array $clean,
  float $gst,
  string $taxMode,
  string $round,
  string $taxType = 'intra'
): array {
  $subtotal = 0;

  foreach ($clean as $it) {
    $subtotal += (float)$it['amount'];
  }

  $subtotal = round($subtotal, 2);

  $taxable = ($taxMode === 'inclusive' && $gst > 0)
    ? $subtotal / (1 + $gst / 100)
    : $subtotal;

  $taxTotal = ($taxMode === 'inclusive')
    ? $subtotal - $taxable
    : $taxable * $gst / 100;

  $roundValue = function ($value) use ($round) {
    return $round === 'up'
      ? ceil($value - 1e-8)
      : ($round === 'nearest'
        ? round($value, 0, PHP_ROUND_HALF_UP)
        : round($value, 2));
  };

  $cgst = $sgst = $igst = 0;

  if ($taxType === 'inter') {
    $igst = $roundValue($taxTotal);
  } else {
    $cgst = $roundValue($taxTotal / 2);
    $sgst = $roundValue($taxTotal / 2);
  }

  $grand = ($taxMode === 'inclusive')
    ? $subtotal
    : ($subtotal + $cgst + $sgst + $igst);

  return [
    'subtotal' => $subtotal,
    'taxable' => round($taxable, 2),
    'cgst' => $cgst,
    'sgst' => $sgst,
    'igst' => $igst,
    'grand' => round($grand, 2),
    'tax_total' => round($taxTotal, 2)
  ];
}

function calculateInvoiceFromTotal(array &$items, float $total, float $rate, string $rounding, string $taxType): array
{
  if (!is_finite($total) || $total <= 0 || round($total, 2) != $total)
    throw new RuntimeException('Enter a valid final amount in rupees and paise.');
  $tax = $total - $total / (1 + $rate / 100);
  $round = fn($v) => $rounding === 'up' ? ceil($v - 1e-8) : ($rounding === 'nearest' ? round($v, 0, PHP_ROUND_HALF_UP) : round($v, 2));
  $cgst = $sgst = $igst = 0;
  if ($taxType === 'inter')
    $igst = $round($tax);
  else
    $cgst = $sgst = $round($tax / 2);
  $subtotal = round($total - $cgst - $sgst - $igst, 2);
  if ($subtotal < 0)
    throw new RuntimeException('Final amount is too small for the selected GST rounding.');
  $quantity = array_sum(array_column($items, 'qty'));
  $allocated = 0;
  $last = count($items) - 1;
  foreach ($items as $i => &$item) {
    $amount = $i === $last ? round($subtotal - $allocated, 2) : round($subtotal * $item['qty'] / $quantity, 2);
    $item['amount'] = $amount;
    $item['rate'] = round($amount / $item['qty'], 2);
    $allocated += $amount;
  }
  unset($item);
  return ['subtotal' => $subtotal, 'taxable' => $subtotal, 'cgst' => $cgst, 'sgst' => $sgst, 'igst' => $igst, 'grand' => $total, 'tax_total' => round($cgst + $sgst + $igst, 2)];
}
function amountWords($number): string
{
  $n = (int) round($number);
  if (!$n)
    return 'Zero Rupees Only';
  $a = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
  $t = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
  $two = function ($x) use ($a, $t) {
    return $x < 20 ? $a[$x] : $t[intdiv($x, 10)] . ($x % 10 ? ' ' . $a[$x % 10] : '');
  };
  $parts = [];
  foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$v, $label])
    if ($n >= $v) {
      $q = intdiv($n, $v);
      $parts[] = $q < 100 ? $two($q) : amountWords($q);
      $parts[] = $label;
      $n %= $v;
    }
  if ($n)
    $parts[] = $two($n);
  return implode(' ', $parts) . ' Rupees Only';
}
function jsonInput(): array
{
  $d = json_decode(file_get_contents('php://input'), true);
  if (!is_array($d))
    throw new RuntimeException('Invalid request data.');
  return $d;
}
function jsonOut(array $data, int $code = 200): never
{
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data);
  exit;
}

function normalizeItems(array $items): array
{
  $out = [];

  foreach ($items as $it) {
    $desc = trim($it['description'] ?? '');
    $qty = (float) ($it['qty'] ?? 0);
    $rate = (float) ($it['rate'] ?? 0);

    if ($desc === '' || $qty <= 0 || $rate < 0) {
      throw new RuntimeException(
        'Every item needs a description, quantity greater than zero and a valid rate.'
      );
    }

    $out[] = [
      'description' => $desc,
      'unit' => trim($it['unit'] ?? ''),
      'qty' => $qty,
      'rate' => $rate,
      'amount' => (($it['item_type'] ?? 'product') === 'accessory' ? 0 : round($qty * $rate, 2)),
      'item_type' => (($it['item_type'] ?? 'product') === 'accessory' ? 'accessory' : 'product'),
      'product_id' => (int) ($it['product_id'] ?? 0),
      // Preserve selected purchase batch ID
      'selected_purchase_id' => (int) (
        $it['selected_purchase_id'] ?? 0
      )
    ];
  }

  if (!$out) {
    throw new RuntimeException('Add at least one item.');
  }

  return $out;
}

function saveCustomer(PDO $pdo, string $name, string $phone, string $gstin, string $address): int
{
  $q = $pdo->prepare("SELECT id FROM customers WHERE name=? ORDER BY id DESC LIMIT 1");
  $q->execute([$name]);
  $id = $q->fetchColumn();
  if ($id) {
    $u = $pdo->prepare('UPDATE customers SET phone=?,gstin=?,address=? WHERE id=?');
    $u->execute([$phone ?: null, $gstin ?: null, $address ?: null, $id]);
    return (int) $id;
  }
  $i = $pdo->prepare('INSERT INTO customers(name,phone,gstin,address) VALUES(?,?,?,?)');
  $i->execute([$name, $phone ?: null, $gstin ?: null, $address ?: null]);
  return (int) $pdo->lastInsertId();
}
