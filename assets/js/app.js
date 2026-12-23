(() => {
  "use strict";

  const body = document.getElementById("itemsBody");
  const form = document.getElementById("invoiceForm");
  const initial = window.INVOICE_INITIAL || null;
  const grandInput = document.getElementById("grandInput");

  if (!body || !form || !grandInput) {
    console.error("Invoice form elements not found.");
    return;
  }

  const num = (v) => Number.parseFloat(v) || 0;

  const money = (n) =>
    "₹" +
    Number(n || 0).toLocaleString("en-IN", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });

  // Product stock indexed by product name.
  const productStock = {};

  // Separate debounce and request controller for every row.
  const searchTimers = new WeakMap();
  const searchControllers = new WeakMap();

  function esc(s) {
    return String(s ?? "").replace(
      /[&"'<>]/g,
      (c) =>
        ({
          "&": "&amp;",
          '"': "&quot;",
          "'": "&#39;",
          "<": "&lt;",
          ">": "&gt;",
        })[c],
    );
  }

  function hideSuggestions(tr) {
    const dropdown = tr.querySelector(".product-suggestions");
    if (dropdown) {
      dropdown.style.display = "none";
    }
  }

  async function searchProducts(tr, searchText) {
    const dropdown = tr.querySelector(".product-suggestions");
    const input = tr.querySelector(".item-description");

    if (!dropdown || !input) return;

    const term = String(searchText || "").trim();

    clearTimeout(searchTimers.get(tr));

    const oldController = searchControllers.get(tr);
    if (oldController) {
      oldController.abort();
    }

    if (!term) {
      dropdown.innerHTML = "";
      dropdown.style.display = "none";
      return;
    }

    dropdown.innerHTML = `
      <div class="product-search-message">
        Searching products...
      </div>
    `;
    dropdown.style.display = "block";

    const timer = setTimeout(async () => {
      const controller = new AbortController();
      searchControllers.set(tr, controller);

      try {
        const response = await fetch(
          "api/products.php?q=" + encodeURIComponent(term),
          {
            method: "GET",
            headers: {
              Accept: "application/json",
            },
            cache: "no-store",
            signal: controller.signal,
          },
        );

        const result = await response.json();

        if (!response.ok || !result.success) {
          throw new Error(result.message || "Product search failed.");
        }

        // Ignore the response if the user has typed something else.
        if (input.value.trim() !== term) return;

        dropdown.innerHTML = "";

        const foundProducts = Array.isArray(result.products)
          ? result.products
          : [];

        if (foundProducts.length === 0) {
          dropdown.innerHTML = `
            <div class="product-search-message">
              No products found.
            </div>
          `;
          return;
        }

        console.log(foundProducts);

        foundProducts.forEach((product) => {
          const name = String(product.product_name || "");

          // Actual product ID from products table.
          const productId = Number(product.product_id || 0);

          // Exact purchase batch ID.
          const purchaseId = Number(product.purchase_id || 0);

          const quantity = Number(product.available_quantity || 0);
          const purchaseDate = String(product.purchase_date || "");

          const option = document.createElement("button");
          option.type = "button";
          option.className = "product-suggestion";

          const nameSpan = document.createElement("span");
          nameSpan.textContent = name + " — " + purchaseDate;

          const stockSpan = document.createElement("small");
          stockSpan.textContent = "Stock: " + quantity.toFixed(3);

          option.appendChild(nameSpan);
          option.appendChild(stockSpan);

          option.addEventListener("mousedown", (e) => {
            e.preventDefault();

            input.value = name;
            updateTankAccessoryVisibility(tr);

            // Store actual product ID.
            input.dataset.productId = String(productId);

            // Store selected purchase batch ID.
            input.dataset.purchaseId = String(purchaseId);

            input.dataset.purchaseQuantity = String(quantity);
            input.dataset.purchaseDate = purchaseDate;

            const hint = tr.querySelector(".item-stock");

            if (hint) {
              hint.textContent =
                "Selected batch: " +
                purchaseDate +
                " | Available: " +
                quantity.toFixed(3);

              hint.style.color = "#16834a";
            }

            hideSuggestions(tr);
            calc();
          });

          dropdown.appendChild(option);
        });

        dropdown.style.display = "block";
      } catch (error) {
        if (error.name === "AbortError") return;

        console.error("Product search error:", error);

        dropdown.innerHTML = `
          <div class="product-search-message product-search-error">
            Unable to fetch products. Please try again.
          </div>
        `;
      }
    }, 300);

    searchTimers.set(tr, timer);
  }

  async function loadAccessoryBatches(tr, kind) {
    const select = tr.querySelector(`.accessory-batch[data-kind="${kind}"]`);
    const note = tr.querySelector(".accessory-note");
    select.innerHTML = '<option value="">Loading purchase batches...</option>';
    select.style.display = 'block';
    try {
      const response = await fetch(`api/accessory_stock.php?kind=${encodeURIComponent(kind)}`, {cache:'no-store'});
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.message || 'Unable to load stock');
      select.innerHTML = '<option value="">Select purchase date / batch</option>';
      (result.batches || []).forEach(batch => {
        const option = document.createElement('option');
        option.value = JSON.stringify({product_id:Number(batch.product_id),purchase_id:Number(batch.purchase_id),rate:Number(batch.final_rate),product_name:String(batch.product_name)});
        option.textContent = `${batch.product_name} | ${batch.purchase_date} | Available: ${Number(batch.available_quantity).toFixed(3)} | Purchase rate: ₹${Number(batch.final_rate).toFixed(2)}`;
        select.appendChild(option);
      });
      if (!result.batches || !result.batches.length) {
        select.innerHTML = '<option value="">No available stock</option>';
      }
      if (note) note.textContent = 'Accessory quantity will match the Self Cleaning Tank quantity.';
    } catch (error) {
      select.innerHTML = '<option value="">Stock could not be loaded</option>';
      if (note) note.textContent = error.message;
    }
  }

  function updateTankAccessoryVisibility(tr) {
    const name = tr.querySelector('.item-description').value.toLowerCase();
    const panel = tr.querySelector('.tank-accessories');
    const isTank = name.includes('self cleaning') && name.includes('tank');
    panel.style.display = isTank ? 'block' : 'none';
    if (!isTank) {
      panel.querySelectorAll('input[type=checkbox]').forEach(cb => cb.checked = false);
      panel.querySelectorAll('select').forEach(sel => { sel.value=''; sel.style.display='none'; });
    }
  }

  function refreshStockHint(tr) {
    const input = tr.querySelector(".item-description");
    const hint = tr.querySelector(".item-stock");

    if (!input || !hint) return;

    const key = input.value.trim().toLowerCase();
    const product = productStock[key];

    if (product) {
      hint.textContent = "Available stock: " + product.quantity.toFixed(3);
      hint.style.color = "#16834a";
    } else {
      hint.textContent = "";
    }
  }

  function addRow(item = {}) {
    const tr = document.createElement("tr");

    tr.innerHTML = `
      <td class="sr-cell"></td>

      <td>
        <div class="product-autocomplete">
          <input
            type="text"
            class="item-description"
            autocomplete="off"
            placeholder="Type product name"
            required
            value="${esc(item.description || "")}"
          >
          <div class="product-suggestions"></div>
        </div>

        <small class="item-stock" style="display:block;font-size:11px;margin-top:3px"></small>
        <div class="tank-accessories" style="display:none;margin-top:8px;padding:8px;border:1px solid #dfe4ed;border-radius:8px">
          <label style="display:block;font-size:12px"><input type="checkbox" class="accessory-toggle" data-kind="stand"> Self Cleaning Stand</label>
          <select class="accessory-batch" data-kind="stand" style="display:none;width:100%;margin:5px 0 8px"></select>
          <label style="display:block;font-size:12px"><input type="checkbox" class="accessory-toggle" data-kind="assembly"> Assembly Kit</label>
          <select class="accessory-batch" data-kind="assembly" style="display:none;width:100%;margin:5px 0 0"></select>
          <small class="accessory-note" style="display:block;margin-top:5px"></small>
        </div>
      </td>

      <td>
        <input
          type="text"
          class="item-unit"
          placeholder="Pcs"
          value="${esc(item.unit || "")}"
        >
      </td>

      <td>
        <input
          type="number"
          class="item-qty numeric"
          min="0.001"
          step="0.001"
          required
          value="${item.qty ?? 1}"
        >
      </td>

      <td>
        <input
          type="number"
          class="item-rate numeric"
          min="0"
          step="0.01"
          required
          value="${item.rate ?? ""}"
        >
      </td>

      <td class="amount-cell">₹0.00</td>

      <td>
        <button
          type="button"
          class="remove-row"
          aria-label="Remove row"
        >×</button>
      </td>
    `;

    body.appendChild(tr);

    const descriptionInput = tr.querySelector(".item-description");

    descriptionInput.dataset.productId = String(Number(item.product_id || 0));

    descriptionInput.dataset.purchaseId = String(
      Number(item.selected_purchase_id || 0),
    );

    // Show restored selection information
    const hint = tr.querySelector(".item-stock");

    if (
      Number(item.product_id || 0) > 0 &&
      Number(item.selected_purchase_id || 0) > 0
    ) {
      if (hint) {
        hint.textContent =
          "Previously selected product and purchase batch restored.";
        hint.style.color = "#16834a";
      }
    }

    tr.querySelectorAll('.accessory-toggle').forEach(toggle => {
      toggle.addEventListener('change', () => {
        const kind = toggle.dataset.kind;
        const select = tr.querySelector(`.accessory-batch[data-kind="${kind}"]`);
        if (toggle.checked) loadAccessoryBatches(tr, kind);
        else { select.value = ''; select.style.display = 'none'; }
      });
    });
    updateTankAccessoryVisibility(tr);

    // Search the API whenever the user types in Description.
    descriptionInput.addEventListener("input", () => {
      // A changed description means the previous batch selection is invalid.
      delete descriptionInput.dataset.productId;
      delete descriptionInput.dataset.purchaseId;
      delete descriptionInput.dataset.purchaseQuantity;
      delete descriptionInput.dataset.purchaseDate;

      const hint = tr.querySelector(".item-stock");
      if (hint) hint.textContent = "";

      updateTankAccessoryVisibility(tr);
      searchProducts(tr, descriptionInput.value);
      calc();
    });

    // Search again when focusing an existing description.
    descriptionInput.addEventListener("focus", () => {
      if (descriptionInput.value.trim()) {
        searchProducts(tr, descriptionInput.value);
      }
    });

    descriptionInput.addEventListener("blur", () => {
      setTimeout(() => hideSuggestions(tr), 150);
    });

    // Other inputs only need invoice calculation.
    tr.querySelectorAll(".item-unit, .item-qty").forEach((input) => {
      input.addEventListener("input", calc);
    });

    // Allow manual Rate editing.
    tr.querySelector(".item-rate").addEventListener("input", () => {
      manualRateMode = true;
      calc();
    });

    tr.querySelector(".remove-row").addEventListener("click", () => {
      const controller = searchControllers.get(tr);
      if (controller) controller.abort();

      clearTimeout(searchTimers.get(tr));

      if (body.children.length === 1) {
        tr.querySelector(".item-description").value = "";
        tr.querySelector(".item-qty").value = 1;
        tr.querySelector(".item-rate").value = "";
        tr.querySelector(".item-unit").value = "";
        tr.querySelector(".item-stock").textContent = "";
        hideSuggestions(tr);
      } else {
        tr.remove();
      }

      calc();
    });

    refreshStockHint(tr);
    calc();
  }

  function roundTax(v, mode) {
    return mode === "up"
      ? Math.ceil(v - 1e-8)
      : mode === "nearest"
        ? Math.floor(v + 0.5)
        : Math.round(v * 100) / 100;
  }

  function words(n) {
    n = Math.round(n);

    if (!n) return "Zero Rupees Only";

    const a = [
      "",
      "One",
      "Two",
      "Three",
      "Four",
      "Five",
      "Six",
      "Seven",
      "Eight",
      "Nine",
      "Ten",
      "Eleven",
      "Twelve",
      "Thirteen",
      "Fourteen",
      "Fifteen",
      "Sixteen",
      "Seventeen",
      "Eighteen",
      "Nineteen",
    ];

    const t = [
      "",
      "",
      "Twenty",
      "Thirty",
      "Forty",
      "Fifty",
      "Sixty",
      "Seventy",
      "Eighty",
      "Ninety",
    ];

    const two = (x) =>
      x < 20 ? a[x] : t[Math.floor(x / 10)] + (x % 10 ? " " + a[x % 10] : "");

    const parts = [];

    [
      [10000000, "Crore"],
      [100000, "Lakh"],
      [1000, "Thousand"],
      [100, "Hundred"],
    ].forEach(([value, label]) => {
      if (n >= value) {
        const q = Math.floor(n / value);

        parts.push(q < 100 ? two(q) : words(q).replace(/ Rupees Only$/, ""));

        parts.push(label);
        n %= value;
      }
    });

    if (n) parts.push(two(n));

    return parts.join(" ") + " Rupees Only";
  }

  let manualRateMode = false;

  function calc() {
    const rows = [...body.rows];

    const rate = num(document.getElementById("gstRate").value);
    const rounding = document.getElementById("roundingMode").value;
    const type = document.getElementById("taxType").value;

    let total = 0;
    let subtotal = 0;

    let cg = 0;
    let sg = 0;
    let ig = 0;

    if (manualRateMode) {
      rows.forEach((tr, index) => {
        const qty = num(tr.querySelector(".item-qty").value);
        const itemRate = num(tr.querySelector(".item-rate").value);

        const amount = Math.round(qty * itemRate * 100) / 100;

        subtotal += amount;

        tr.querySelector(".sr-cell").textContent = index + 1;

        tr.querySelector(".amount-cell").textContent = money(amount);
      });

      subtotal = Math.round(subtotal * 100) / 100;

      // Calculate GST on taxable subtotal.
      const rawTax = (subtotal * rate) / 100;

      cg = type === "intra" ? roundTax(rawTax / 2, rounding) : 0;
      sg = type === "intra" ? roundTax(rawTax / 2, rounding) : 0;
      ig = type === "inter" ? roundTax(rawTax, rounding) : 0;

      total = Math.round((subtotal + cg + sg + ig) * 100) / 100;

      // Update grand total automatically.
      grandInput.value = total.toFixed(2);
    } else {
      // EXISTING AUTOMATIC CALCULATION MODE
      total = Math.round(num(grandInput.value) * 100) / 100;

      const rawTax = total - total / (1 + rate / 100);

      cg = type === "intra" ? roundTax(rawTax / 2, rounding) : 0;
      sg = type === "intra" ? roundTax(rawTax / 2, rounding) : 0;
      ig = type === "inter" ? roundTax(rawTax, rounding) : 0;

      subtotal = Math.max(0, Math.round((total - cg - sg - ig) * 100) / 100);

      const qtyTotal = rows.reduce(
        (sum, tr) => sum + num(tr.querySelector(".item-qty").value),
        0,
      );

      let allocated = 0;

      rows.forEach((tr, index) => {
        const qty = num(tr.querySelector(".item-qty").value);

        let amount = 0;

        if (index === rows.length - 1) {
          amount = Math.round((subtotal - allocated) * 100) / 100;
        } else if (qtyTotal > 0) {
          amount = Math.round(((subtotal * qty) / qtyTotal) * 100) / 100;
        }

        allocated += amount;

        tr.querySelector(".sr-cell").textContent = index + 1;

        tr.querySelector(".item-rate").value = qty
          ? (amount / qty).toFixed(2)
          : "";

        tr.querySelector(".amount-cell").textContent = money(amount);
      });
    }

    document.getElementById("subtotalView").textContent = money(subtotal);
    document.getElementById("taxableView").textContent = money(subtotal);
    document.getElementById("cgstView").textContent = money(cg);
    document.getElementById("sgstView").textContent = money(sg);
    document.getElementById("igstView").textContent = money(ig);

    document.getElementById("halfRate").textContent = `(${rate / 2}%)`;
    document.getElementById("halfRate2").textContent = `(${rate / 2}%)`;

    document.getElementById("wordsView").textContent = words(total);
  }

  grandInput.addEventListener("input", () => {
    manualRateMode = false;
    calc();
  });

  document.getElementById("addRow").addEventListener("click", () => {
    addRow();
  });

  ["gstRate", "roundingMode", "taxType"].forEach((id) => {
    document.getElementById(id).addEventListener("change", calc);
  });

  document.getElementById("resetBtn").addEventListener("click", () => {
    setTimeout(() => {
      body.innerHTML = "";
      addRow();
      calc();
    }, 0);
  });

  form.addEventListener("submit", async (e) => {
    e.preventDefault();

    if (!form.reportValidity()) return;

    const data = Object.fromEntries(new FormData(form).entries());

    data.final_total = num(grandInput.value);

    data.items = [];
    let accessoryBatchMissing = false;
    [...body.rows].forEach((tr) => {
      const descriptionInput = tr.querySelector(".item-description");
      if (descriptionInput.value.trim()) data.items.push({
        description: descriptionInput.value.trim(), unit: tr.querySelector(".item-unit").value.trim(),
        qty: num(tr.querySelector(".item-qty").value), rate: num(tr.querySelector(".item-rate").value),
        product_id: Number(descriptionInput.dataset.productId || 0),
        selected_purchase_id: Number(descriptionInput.dataset.purchaseId || 0), item_type: 'product'
      });
      tr.querySelectorAll('.accessory-toggle:checked').forEach(toggle => {
        const kind = toggle.dataset.kind;
        const select = tr.querySelector(`.accessory-batch[data-kind="${kind}"]`);
        if (!select.value) { accessoryBatchMissing = true; return; }
        const selected = JSON.parse(select.value);
        data.items.push({
          description: selected.product_name || (kind === 'stand' ? 'Self Cleaning Stand' : 'Assembly Kit'),
          unit: 'Pcs', qty: num(tr.querySelector('.item-qty').value), rate: selected.rate,
          product_id: selected.product_id, selected_purchase_id: selected.purchase_id, item_type: 'accessory'
        });
      });
    });
    if (accessoryBatchMissing) {
      alert('Please select a purchase date / batch for each selected accessory.');
      return;
    }

    const id = Number(data.id || 0);
    const url = id ? "api/update_invoice.php" : "api/save_invoice.php";

    const btn = document.getElementById("saveBtn");
    const msg = document.getElementById("message");

    btn.disabled = true;
    btn.textContent = "Saving…";

    msg.className = "message";
    msg.textContent = "";

    try {
      const response = await fetch(url, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify(data),
      });

      const result = await response.json();

      if (!response.ok || !result.success) {
        throw new Error(result.message || "Unable to save invoice.");
      }

      msg.className = "message success";

      msg.innerHTML = `
        ${esc(result.message)}
        <a href="${esc(result.print_url)}" target="_blank" rel="noopener">
          Open / Print invoice ↗
        </a>
        · <a href="invoices.php">Invoice history</a>
      `;

      if (result.bill_no) {
        msg.innerHTML += `<br>Bill number: <b>${esc(result.bill_no)}</b>`;
      }
    } catch (error) {
      msg.className = "message error";
      msg.textContent = error.message;
    } finally {
      btn.disabled = false;
      btn.textContent = id ? "Update invoice" : "Save invoice";
    }
  });

  function initialize() {
    if (initial) {
      document.getElementById("gstRate").value = initial.gst_rate;
      document.getElementById("roundingMode").value = initial.rounding_mode;
      document.getElementById("taxType").value = initial.tax_type || "intra";

      const savedItems = initial.items || [];
      savedItems.filter(item => item.item_type !== 'accessory').forEach(item => addRow(item));
      savedItems.filter(item => item.item_type === 'accessory').forEach(async accessory => {
        const kind = /assembly/i.test(accessory.description) ? 'assembly' : 'stand';
        const tankRow = [...body.rows].find(row => {
          const value = row.querySelector('.item-description').value.toLowerCase();
          return value.includes('self cleaning') && value.includes('tank');
        });
        if (!tankRow) return;
        const toggle = tankRow.querySelector(`.accessory-toggle[data-kind="${kind}"]`);
        toggle.checked = true;
        await loadAccessoryBatches(tankRow, kind);
        const select = tankRow.querySelector(`.accessory-batch[data-kind="${kind}"]`);
        [...select.options].forEach(option => {
          if (!option.value) return;
          try { const batch = JSON.parse(option.value); if (batch.product_id === Number(accessory.product_id) && batch.purchase_id === Number(accessory.selected_purchase_id)) select.value = option.value; } catch (_) {}
        });
      });
    } else {
      addRow();
    }

    calc();
  }

  // No loadProducts() call. Products are fetched while typing.
  initialize();
})();
