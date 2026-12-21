<?php
require_once __DIR__ . '/../../config/database.php';
/**
 * Vivek Enterprises - Profit & Loss helpers.
 * Requires the application's existing $pdo (PDO connection).
 */
function pl_money($value)
{
  return '₹' . number_format((float)$value, 2);
}

function pl_date_range()
{
  $today = date('Y-m-d');
  $start = isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date'])
    ? $_GET['start_date'] : date('Y-m-01');
  $end = isset($_GET['end_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date'])
    ? $_GET['end_date'] : $today;
  if ($start > $end) {
    $tmp = $start;
    $start = $end;
    $end = $tmp;
  }
  return array($start, $end);
}

/**
 * The invoice_items.amount in this application is the taxable line amount.
 * Invoice tax is apportioned to each line by its share of invoices.taxable.
 * Purchase cost is product_purchases.final_rate, per the administrator's choice.
 * Both sides are therefore compared GST-inclusive (cash-value spread).
 */
function pl_sales_gross_expression()
{
  return "(
        CASE
          WHEN COALESCE(i.taxable, 0) > 0
          THEN (
            ii.amount +
            ((COALESCE(i.cgst,0) + COALESCE(i.sgst,0) + COALESCE(i.igst,0))
              * ii.amount / i.taxable)
          )
          ELSE ii.amount
        END
    )";
}

function pl_get_summary(PDO $pdo, $start, $end)
{
  $salesExpr = pl_sales_gross_expression();

  $sql = "
      SELECT
        COALESCE(SUM(x.sales_value),0) AS sales_value,
        COALESCE(SUM(x.purchase_cost),0) AS purchase_cost,
        COALESCE(SUM(x.sales_value - x.purchase_cost),0) AS gross_profit,
        COALESCE(SUM(x.sold_qty),0) AS sold_qty
      FROM (
        SELECT
          (isa.quantity / NULLIF(ii.qty,0)) * $salesExpr AS sales_value,
          CASE
            WHEN EXISTS (
              SELECT 1
              FROM products p
              WHERE p.id = isa.product_id
              AND p.product_quantity IN (100, 200, 300, 500, 750, 1000, 1500, 2000, 2500)
            )
            THEN (isa.quantity / NULLIF(pp.quantity, 0)) * pp.total_amount
            ELSE isa.quantity * pp.final_rate
            END AS purchase_cost,
          isa.quantity AS sold_qty
        FROM invoice_stock_allocations isa
        INNER JOIN invoices i ON i.id = isa.invoice_id
        INNER JOIN invoice_items ii ON ii.id = isa.invoice_item_id
        INNER JOIN product_purchases pp ON pp.id = isa.purchase_id
        WHERE i.invoice_date BETWEEN ? AND ?
      ) x
    ";
  $stmt = $pdo->prepare($sql);
  $stmt->execute(array($start, $end));
  $summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: array();

  $expenseStmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM business_expenses
        WHERE expense_date BETWEEN ? AND ?
    ");
  $expenseStmt->execute(array($start, $end));
  $expenses = (float)$expenseStmt->fetchColumn();

  $summary['sales_value'] = (float)($summary['sales_value'] ?? 0);
  $summary['purchase_cost'] = (float)($summary['purchase_cost'] ?? 0);
  $summary['gross_profit'] = (float)($summary['gross_profit'] ?? 0);
  $summary['sold_qty'] = (float)($summary['sold_qty'] ?? 0);
  $summary['expenses'] = $expenses;
  $summary['net_profit'] = $summary['gross_profit'] - $expenses;
  $summary['margin'] = $summary['sales_value'] > 0
    ? ($summary['gross_profit'] / $summary['sales_value']) * 100 : 0;
  return $summary;
}

function pl_get_product_summary(PDO $pdo, $start, $end)
{
  $salesExpr = pl_sales_gross_expression();
  $sql = "
      SELECT
        p.id AS product_id,
        p.product_name,
        SUM(isa.quantity) AS sold_qty,
        SUM((isa.quantity / NULLIF(ii.qty,0)) * $salesExpr) AS sales_value,
        SUM(
          CASE
            WHEN p.product_quantity IN (100, 200, 300, 500, 750, 1000, 1500, 2000, 2500)
            THEN (isa.quantity / NULLIF(pp.quantity, 0)) * pp.total_amount
            ELSE isa.quantity * pp.final_rate
          END
        ) AS purchase_cost,

        SUM((isa.quantity / NULLIF(ii.qty,0)) * $salesExpr)
        - SUM(
          CASE
            WHEN p.product_quantity IN (100, 200, 300, 500, 750, 1000, 1500, 2000, 2500)
            THEN (isa.quantity / NULLIF(pp.quantity, 0)) * pp.total_amount
            ELSE isa.quantity * pp.final_rate
        END
          ) AS gross_profit,
        COUNT(DISTINCT i.id) AS invoice_count
      FROM invoice_stock_allocations isa
      INNER JOIN invoices i ON i.id = isa.invoice_id
      INNER JOIN invoice_items ii ON ii.id = isa.invoice_item_id
      INNER JOIN products p ON p.id = isa.product_id
      INNER JOIN product_purchases pp ON pp.id = isa.purchase_id
      WHERE i.invoice_date BETWEEN ? AND ?
      GROUP BY p.id, p.product_name
      ORDER BY gross_profit DESC, p.product_name ASC
    ";
  $stmt = $pdo->prepare($sql);
  $stmt->execute(array($start, $end));
  return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function pl_get_unallocated(PDO $pdo, $start, $end)
{
  $salesExpr = pl_sales_gross_expression();
  $sql = "
      SELECT
        i.id AS invoice_id,
        i.bill_no,
        i.invoice_date,
        i.bill_to,
        ii.id AS invoice_item_id,
        ii.description,
        ii.qty,
        COALESCE(a.allocated_qty,0) AS allocated_qty,
        GREATEST(ii.qty - COALESCE(a.allocated_qty,0),0) AS unallocated_qty,
        CASE WHEN ii.qty > 0
          THEN (GREATEST(ii.qty - COALESCE(a.allocated_qty,0),0) / ii.qty) * $salesExpr
          ELSE 0 END AS unallocated_sales_value
      FROM invoices i
      INNER JOIN invoice_items ii ON ii.invoice_id = i.id
      LEFT JOIN (
        SELECT invoice_item_id, SUM(quantity) AS allocated_qty
        FROM invoice_stock_allocations
        GROUP BY invoice_item_id
      ) a ON a.invoice_item_id = ii.id
      WHERE i.invoice_date BETWEEN ? AND ?
        AND GREATEST(ii.qty - COALESCE(a.allocated_qty,0),0) > 0
      ORDER BY i.invoice_date DESC, i.id DESC, ii.id ASC
    ";
  $stmt = $pdo->prepare($sql);
  $stmt->execute(array($start, $end));
  return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function pl_get_product_transactions(PDO $pdo, $productId, $start, $end)
{
  $salesExpr = pl_sales_gross_expression();
  $sql = "
      SELECT
        i.bill_no, i.invoice_date, i.bill_to,
        ii.description, ii.qty AS invoice_item_qty, ii.rate AS sale_rate_taxable,
        isa.quantity AS allocated_qty,
        pp.id AS purchase_id, pp.purchase_date,
        pp.product_name_snapshot,
        pp.final_rate AS purchase_rate_incl_gst,
        CASE
          WHEN EXISTS (
            SELECT 1
            FROM products p
            WHERE p.id = isa.product_id
            AND p.product_quantity IN (100, 200, 300, 500, 750, 1000, 1500, 2000, 2500)
          )
          THEN (isa.quantity / NULLIF(pp.quantity, 0)) * pp.total_amount
          ELSE isa.quantity * pp.final_rate
          END AS purchase_cost,
        ((isa.quantity / NULLIF(ii.qty,0)) * $salesExpr) AS sales_value,
        ((isa.quantity / NULLIF(ii.qty,0)) * $salesExpr)
        -
        CASE
          WHEN EXISTS (
            SELECT 1
            FROM products p
            WHERE p.id = isa.product_id
              AND p.product_quantity IN (100, 200, 300, 500, 750, 1000, 1500, 2000, 2500)
          )
          THEN (isa.quantity / NULLIF(pp.quantity, 0)) * pp.total_amount
          ELSE isa.quantity * pp.final_rate
          END AS gross_profit
      FROM invoice_stock_allocations isa
      INNER JOIN invoices i ON i.id = isa.invoice_id
      INNER JOIN invoice_items ii ON ii.id = isa.invoice_item_id
      INNER JOIN product_purchases pp ON pp.id = isa.purchase_id
      WHERE isa.product_id = ?
        AND i.invoice_date BETWEEN ? AND ?
      ORDER BY i.invoice_date DESC, i.id DESC, isa.id DESC
    ";
  $stmt = $pdo->prepare($sql);
  $stmt->execute(array($productId, $start, $end));
  return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
