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

        <small
          class="item-stock"
          style="display:block;font-size:11px;margin-top:3px"
        ></small>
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
          readonly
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

    // Search the API whenever the user types in Description.
    descriptionInput.addEventListener("input", () => {
      // A changed description means the previous batch selection is invalid.
      delete descriptionInput.dataset.productId;
      delete descriptionInput.dataset.purchaseId;
      delete descriptionInput.dataset.purchaseQuantity;
      delete descriptionInput.dataset.purchaseDate;

      const hint = tr.querySelector(".item-stock");
      if (hint) hint.textContent = "";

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

  function calc() {
    const rows = [...body.rows];

    const total = Math.round(num(grandInput.value) * 100) / 100;
    const rate = num(document.getElementById("gstRate").value);
    const rounding = document.getElementById("roundingMode").value;
    const type = document.getElementById("taxType").value;

    const rawTax = total - total / (1 + rate / 100);

    const cg = type === "intra" ? roundTax(rawTax / 2, rounding) : 0;
    const sg = type === "intra" ? roundTax(rawTax / 2, rounding) : 0;
    const ig = type === "inter" ? roundTax(rawTax, rounding) : 0;

    const subtotal = Math.max(
      0,
      Math.round((total - cg - sg - ig) * 100) / 100,
    );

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

    document.getElementById("subtotalView").textContent = money(subtotal);
    document.getElementById("taxableView").textContent = money(subtotal);
    document.getElementById("cgstView").textContent = money(cg);
    document.getElementById("sgstView").textContent = money(sg);
    document.getElementById("igstView").textContent = money(ig);

    document.getElementById("halfRate").textContent = `(${rate / 2}%)`;
    document.getElementById("halfRate2").textContent = `(${rate / 2}%)`;

    document.getElementById("wordsView").textContent = words(total);
  }

  grandInput.addEventListener("input", calc);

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

    data.items = [...body.rows].map((tr) => {
      const descriptionInput = tr.querySelector(".item-description");

      return {
        description: descriptionInput.value.trim(),

        unit: tr.querySelector(".item-unit").value.trim(),

        qty: num(tr.querySelector(".item-qty").value),

        rate: num(tr.querySelector(".item-rate").value),

        // Actual product ID.
        product_id: Number(descriptionInput.dataset.productId || 0),

        // Exact selected purchase batch ID.
        selected_purchase_id: Number(descriptionInput.dataset.purchaseId || 0),
      };
    });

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

      (initial.items || []).forEach((item) => addRow(item));
    } else {
      addRow();
    }

    calc();
  }

  // No loadProducts() call. Products are fetched while typing.
  initialize();
})();
