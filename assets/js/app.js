(() => {
  const body = document.getElementById("itemsBody"),
    form = document.getElementById("invoiceForm"),
    initial = window.INVOICE_INITIAL || null;
  const num = (v) => Number.parseFloat(v) || 0,
    money = (n) =>
      "₹" +
      Number(n || 0).toLocaleString("en-IN", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      });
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
  function addRow(item = {}) {
    const tr = document.createElement("tr");
    tr.innerHTML = `<td class="sr-cell"></td><td><input class="item-description" placeholder="Product / service" required value="${esc(item.description)}"></td><td><input class="item-unit" placeholder="Pcs" value="${esc(item.unit)}"></td><td><input class="item-qty numeric" type="number" min="0.001" step="0.001" required value="${item.qty ?? 1}"></td><td><input class="item-rate numeric" type="number" readonly min="0" step="0.01" required value="${item.rate ?? ""}"></td><td class="amount-cell">₹0.00</td><td><button type="button" class="remove-row" aria-label="Remove row">×</button></td>`;
    body.appendChild(tr);
    tr.querySelectorAll("input").forEach((x) =>
      x.addEventListener("input", calc),
    );
    tr.querySelector(".remove-row").addEventListener("click", () => {
      if (body.children.length === 1) {
        tr.querySelector(".item-description").value = "";
        tr.querySelector(".item-qty").value = 1;
        tr.querySelector(".item-rate").value = "";
        tr.querySelector(".item-unit").value = "";
      } else tr.remove();
      calc();
    });
    calc();
  }
  function roundTax(v, m) {
    return m === "up"
      ? Math.ceil(v - 1e-8)
      : m === "nearest"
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
      ],
      t = [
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
    let p = [];
    [
      [10000000, "Crore"],
      [100000, "Lakh"],
      [1000, "Thousand"],
      [100, "Hundred"],
    ].forEach(([v, l]) => {
      if (n >= v) {
        let q = Math.floor(n / v);
        p.push(q < 100 ? two(q) : words(q).replace(/ Rupees Only$/, ""));
        p.push(l);
        n %= v;
      }
    });
    if (n) p.push(two(n));
    return p.join(" ") + " Rupees Only";
  }
  const grandInput = document.getElementById("grandInput");
  function calc() {
    const rows = [...body.rows],
      total = Math.round(num(grandInput.value) * 100) / 100,
      rate = num(document.getElementById("gstRate").value),
      round = document.getElementById("roundingMode").value,
      type = document.getElementById("taxType").value;
    const rawTax = total - total / (1 + rate / 100),
      cg = type === "intra" ? roundTax(rawTax / 2, round) : 0,
      sg = type === "intra" ? roundTax(rawTax / 2, round) : 0,
      ig = type === "inter" ? roundTax(rawTax, round) : 0,
      sub = Math.max(0, Math.round((total - cg - sg - ig) * 100) / 100);
    const qtyTotal = rows.reduce(
      (n, tr) => n + num(tr.querySelector(".item-qty").value),
      0,
    );
    let allocated = 0;
    rows.forEach((tr, i) => {
      const qty = num(tr.querySelector(".item-qty").value),
        amount =
          i === rows.length - 1
            ? Math.round((sub - allocated) * 100) / 100
            : Math.round(((sub * qty) / qtyTotal) * 100) / 100;
      allocated += amount;
      tr.querySelector(".sr-cell").textContent = i + 1;
      tr.querySelector(".item-rate").value = qty
        ? (amount / qty).toFixed(2)
        : "";
      tr.querySelector(".amount-cell").textContent = money(amount);
    });
    document.getElementById("subtotalView").textContent = money(sub);
    document.getElementById("taxableView").textContent = money(sub);
    document.getElementById("cgstView").textContent = money(cg);
    document.getElementById("sgstView").textContent = money(sg);
    document.getElementById("igstView").textContent = money(ig);
    document.getElementById("halfRate").textContent = `(${rate / 2}%)`;
    document.getElementById("halfRate2").textContent = `(${rate / 2}%)`;
    document.getElementById("wordsView").textContent = words(total);
  }
  grandInput.addEventListener("input", calc);
  document.getElementById("addRow").addEventListener("click", () => addRow());
  ["gstRate", "roundingMode", "taxType"].forEach((id) =>
    document.getElementById(id).addEventListener("change", calc),
  );
  document.getElementById("resetBtn").addEventListener("click", () =>
    setTimeout(() => {
      body.innerHTML = "";
      addRow();
      calc();
    }, 0),
  );
  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!form.reportValidity()) return;
    let data = Object.fromEntries(new FormData(form).entries());
    data.final_total = num(grandInput.value);
    data.items = [...body.rows].map((tr) => ({
      description: tr.querySelector(".item-description").value.trim(),
      unit: tr.querySelector(".item-unit").value.trim(),
      qty: num(tr.querySelector(".item-qty").value),
      rate: num(tr.querySelector(".item-rate").value),
    }));
    const id = Number(data.id || 0),
      url = id ? "api/update_invoice.php" : "api/save_invoice.php",
      btn = document.getElementById("saveBtn"),
      msg = document.getElementById("message");
    btn.disabled = true;
    btn.textContent = "Saving…";
    msg.className = "message";
    msg.textContent = "";
    try {
      const r = await fetch(url, {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(data),
        }),
        j = await r.json();
      if (!r.ok || !j.success) throw Error(j.message || "Unable to save.");
      msg.className = "message success";
      msg.innerHTML = `${esc(j.message)} <a href="${esc(j.print_url)}" target="_blank" rel="noopener">Open / Print invoice ↗</a> · <a href="invoices.php">Invoice history</a>`;
      if (j.bill_no)
        msg.innerHTML += `<br>Bill number: <b>${esc(j.bill_no)}</b>`;
    } catch (err) {
      msg.className = "message error";
      msg.textContent = err.message;
    } finally {
      btn.disabled = false;
      btn.textContent = id ? "Update invoice" : "Save invoice";
    }
  });
  if (initial) {
    document.getElementById("gstRate").value = initial.gst_rate;
    document.getElementById("roundingMode").value = initial.rounding_mode;
    document.getElementById("taxType").value = initial.tax_type || "intra";
    (initial.items || []).forEach(addRow);
  } else {
    addRow();
  }
  calc();
})();
