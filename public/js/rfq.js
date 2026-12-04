(function () {
  // No external secrets, no third-party inquiry delivery, no browser-exposed tokens.
  // Public inquiries go only to the same-origin secure backend.

  var T = {
    fa: { ok: "درخواست شما ثبت شد. به‌زودی پاسخ می‌دهیم.", err: "ارسال نشد. لطفاً دوباره تلاش کنید یا به واتساپ پیام دهید.", need: "لطفاً این فیلد را پر کنید.", email: "ایمیل معتبر نیست.", phone: "شماره تلفن معتبر نیست.", sending: "در حال ارسال…",
      filesErr: "فایل‌های پیوست نامعتبرند.", head: "درخواست استعلام قیمت — سایت آرایه مدرن",
      l: { company: "نام شرکت", name: "نام و نام خانوادگی", email: "ایمیل", phone: "تلفن / واتساپ", industry: "صنعت هدف", service: "خدمت درخواستی", material: "متریال", quantity: "تعداد", delivery: "زمان تحویل", dimensions: "ابعاد", message: "شرح پروژه" } },
    en: { ok: "Your enquiry has been received. We will reply shortly.", err: "Sending failed. Please try again or message us on WhatsApp.", need: "Please fill in this field.", email: "That email address is not valid.", phone: "That phone number is not valid.", sending: "Sending…",
      filesErr: "Invalid attachments.", head: "Price enquiry — Araye Modern website",
      l: { company: "Company", name: "Full name", email: "Email", phone: "Phone / WhatsApp", industry: "Target industry", service: "Requested service", material: "Material", quantity: "Quantity", delivery: "Delivery time", dimensions: "Dimensions", message: "Project details" } },
    ar: { ok: "تم استلام طلبك. سنرد عليك قريباً.", err: "فشل الإرسال. يرجى المحاولة مجدداً أو مراسلتنا على واتساب.", need: "يرجى تعبئة هذا الحقل.", email: "البريد الإلكتروني غير صالح.", phone: "رقم الهاتف غير صالح.", sending: "جارٍ الإرسال…",
      filesErr: "المرفقات غير صالحة.", head: "طلب عرض سعر — موقع آرایه مدرن",
      l: { company: "اسم الشركة", name: "الاسم الكامل", email: "البريد الإلكتروني", phone: "الهاتف / واتساب", industry: "القطاع المستهدف", service: "الخدمة المطلوبة", material: "المادة", quantity: "الكمية", delivery: "مدة التسليم", dimensions: "الأبعاد", message: "تفاصيل المشروع" } }
  };

  var ENDPOINT = "/api/public/inquiries";
  var MAX_FILE = 10 * 1024 * 1024; // 10 MB per attachment (server also validates)
  var MAX_TOTAL = 20 * 1024 * 1024;
  var ALLOWED_FILE = /\.(cad|step|stp|stl|dxf|dwg|iges|igs|pdf|zip|rar|7z|jpg|jpeg|png|webp|heic|txt|csv)$/i;
  var BAD_FILE = /\.(exe|bat|cmd|com|scr|msi|js|vbs|ps1|sh|php|phtml|jsp|asp|aspx|cgi|pl|py|rb|svg|html|htm|xml|xhtml|swf)$/i;

  function toast(form, msg, ok) {
    var box = form.parentNode.querySelector(".rfq-msg");
    if (!box) { box = document.createElement("div"); box.setAttribute("role", "status"); form.parentNode.insertBefore(box, form.nextSibling); }
    box.textContent = msg; box.className = "rfq-msg " + (ok ? "is-ok" : "is-err");
  }

  function digitsOnly(s) {
    var fa = "۰۱۲۳۴۵۶۷۸۹", ar = "٠١٢٣٤٥٦٧٨٩";
    return s.replace(/[۰-۹٠-٩]/g, function (ch) { var i = fa.indexOf(ch); if (i >= 0) return String(i); return String(ar.indexOf(ch)); });
  }

  function val(el) { return el && el.value ? el.value.trim() : ""; }

  function validateFile(input, t) {
    if (!input || !input.files) return null;
    var total = 0;
    for (var i = 0; i < input.files.length; i++) {
      var f = input.files[i]; total += f.size;
      if (f.size > MAX_FILE || total > MAX_TOTAL) return t.filesErr;
      var name = f.name || "";
      if (BAD_FILE.test(name) || !ALLOWED_FILE.test(name)) return t.filesErr;
      // reject obvious script/html content by extension already; server re-checks magic bytes.
    }
    return null;
  }

  function readAsBase64(file) {
    return new Promise(function (resolve, reject) {
      var r = new FileReader(); r.onload = function () { var s = String(r.result || ""); resolve(s.split(",")[1] || ""); }; r.onerror = reject; r.readAsDataURL(file);
    });
  }

  Array.prototype.forEach.call(document.querySelectorAll("form[data-rfq]"), function (form) {
    var lang = form.getAttribute("data-lang") || "fa"; var t = T[lang] || T.fa;
    var btn = form.querySelector('button[type="submit"]');

    function validate() {
      var bad = null;
      Array.prototype.forEach.call(form.querySelectorAll("[required]"), function (el) {
        if (bad || el.type === "hidden") return; if (el.type !== "file" && el.offsetParent === null) return; if (!val(el)) bad = el;
      });
      if (bad) { toast(form, t.need, false); bad.focus(); return false; }
      var em = form.querySelector('[name="email"]');
      if (em && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(val(em))) { toast(form, t.email, false); em.focus(); return false; }
      var ph = form.querySelector('[name="phone"]');
      if (ph && digitsOnly(val(ph)).replace(/[^0-9]/g, "").length < 8) { toast(form, t.phone, false); ph.focus(); return false; }
      var files = form.querySelector('input[type="file"]');
      var fileErr = validateFile(files, t); if (fileErr) { toast(form, fileErr, false); return false; }
      return true;
    }

    function collectFields() {
      var data = {};
      Array.prototype.forEach.call(form.querySelectorAll("input,select,textarea"), function (el) {
        var k = el.getAttribute("name"); if (!k || k === "_form_id" || k === "website" || k === "drawings") return;
        var v = val(el); if (!v) return; data[k] = v;
      });
      data.lang = lang; data.source_url = (location && location.href) ? location.href.split("#")[0] : "";
      return data;
    }

    form.addEventListener("submit", function (ev) {
      var hp = form.querySelector('[name="website"]'); if (hp && val(hp)) { ev.preventDefault(); return; } // honeypot silent
      if (!validate()) { ev.preventDefault(); return; }
      ev.preventDefault();

      var label = btn ? btn.innerHTML : ""; if (btn) { btn.disabled = true; btn.textContent = t.sending; }
      var payload = collectFields();
      var filesInput = form.querySelector('input[type="file"][name="drawings"]');
      var filePromises = [];
      if (filesInput && filesInput.files && filesInput.files.length) {
        Array.prototype.forEach.call(filesInput.files, function (f) {
          filePromises.push(readAsBase64(f).then(function (b64) { return { name: f.name, mime: f.type || "application/octet-stream", size: f.size, dataBase64: b64 }; }));
        });
      }

      Promise.all(filePromises).then(function (drawings) {
        if (drawings.length) payload.drawings = drawings;
        return fetch(ENDPOINT, {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify(payload),
          credentials: "same-origin"
        }).then(function (r) { return r.ok ? r.json().catch(function(){return{ok:true};}).then(function(){return "ok";}) : "fail"; }).catch(function () { return "fail"; });
      }).then(function (result) {
        if (result === "ok") { form.reset(); toast(form, t.ok, true); } else { toast(form, t.err, false); }
      }).then(function () { if (btn) { btn.disabled = false; btn.innerHTML = label; } });
    });
  });
})();
