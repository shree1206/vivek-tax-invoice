Profit & Loss correction (23-Dec-2026)

Updated files:
- profit_loss/includes/profit_functions.php
- profit_loss/index.php
- profit_loss/product_profit.php

Self Cleaning Tank stand and assembly kit allocations are now included in the
Profit & Loss report at their actual selected purchase-batch cost. Their P&L
sales value is treated as equal to that same purchase cost, so they increase
reported sales and purchase cost equally and contribute zero gross profit or
loss. The tank's own sales value and purchase cost continue to determine the
tank gross spread. Net operating result continues to be gross spread less
business expenses.

No invoice creation/editing, customer invoice pricing, stock deduction, GST,
or normal product allocation logic was changed by this correction.
