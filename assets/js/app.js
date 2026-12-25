// «شفاء» — JavaScript محلي دون مكتبات: قائمة جوال، تأكيد حذف،
// بحث فوري AJAX، فحص توفر الموعد، صفوف ديناميكية، رسم بياني Canvas
document.addEventListener('DOMContentLoaded', function () {

  // قائمة الجوال
  var menuBtn = document.getElementById('menuBtn');
  var sidebar = document.getElementById('sidebar');
  if (menuBtn && sidebar) {
    menuBtn.addEventListener('click', function () { sidebar.classList.toggle('open'); });
  }

  // تأكيد قبل الحذف/الإلغاء
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (!confirm(form.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  // بحث فوري عن المرضى (AJAX) — يعيد رسم جسم الجدول
  var searchInput = document.getElementById('patientSearch');
  var patientRows = document.getElementById('patientRows');
  if (searchInput && patientRows) {
    var timer = null;
    searchInput.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        fetch('ajax_patients.php?q=' + encodeURIComponent(searchInput.value))
          .then(function (r) { return r.json(); })
          .then(function (rows) {
            if (!rows.length) {
              patientRows.innerHTML = '<tr><td colspan="6" style="text-align:center">لا توجد نتائج مطابقة</td></tr>';
              return;
            }
            patientRows.innerHTML = rows.map(function (p) {
              return '<tr><td>' + p.id + '</td><td><a href="patient_view.php?id=' + p.id + '">' + p.full_name + '</a></td>'
                + '<td>' + (p.gender === 'male' ? 'ذكر' : 'أنثى') + '</td><td dir="ltr">' + p.phone + '</td>'
                + '<td>' + (p.blood_type || '—') + '</td>'
                + '<td><a class="btn btn-small btn-ghost" href="patient_view.php?id=' + p.id + '">الملف</a> '
                + '<a class="btn btn-small btn-ghost" href="appointment_form.php?patient_id=' + p.id + '">حجز موعد</a></td></tr>';
            }).join('');
          })
          .catch(function () { /* يبقى البحث الخادمي بديلًا */ });
      }, 250);
    });
  }

  // فحص توفر موعد الطبيب (AJAX) في نموذج الحجز
  var doctorSel = document.getElementById('doctor_id');
  var dateInp   = document.getElementById('appointment_date');
  var timeInp   = document.getElementById('appointment_time');
  var availBox  = document.getElementById('availability');
  if (doctorSel && dateInp && timeInp && availBox) {
    var check = function () {
      if (!doctorSel.value || !dateInp.value || !timeInp.value) { availBox.textContent = ''; return; }
      var exclude = document.getElementById('appointment_id');
      var url = 'ajax_availability.php?doctor_id=' + doctorSel.value
              + '&date=' + dateInp.value + '&time=' + timeInp.value
              + '&exclude=' + (exclude ? exclude.value : 0);
      fetch(url).then(function (r) { return r.json(); }).then(function (res) {
        availBox.textContent = res.message;
        availBox.className = 'availability ' + (res.available ? 'ok' : 'busy');
      });
    };
    [doctorSel, dateInp, timeInp].forEach(function (el) { el.addEventListener('change', check); });
    check();
  }

  // صفوف ديناميكية (أدوية الوصفة / بنود الفاتورة) في صفحة الزيارة
  document.querySelectorAll('[data-add-row]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var tbody = document.getElementById(btn.getAttribute('data-add-row'));
      var template = tbody.querySelector('tr.template');
      if (!template) return;
      var clone = template.cloneNode(true);
      clone.classList.remove('template');
      clone.style.display = '';
      clone.querySelectorAll('input,select').forEach(function (el) {
        el.disabled = false;
        if (el.tagName === 'INPUT') el.value = '';
      });
      tbody.appendChild(clone);
      bindRemoveButtons();
    });
  });
  function bindRemoveButtons() {
    document.querySelectorAll('.remove-row').forEach(function (btn) {
      btn.onclick = function () { btn.closest('tr').remove(); };
    });
  }
  bindRemoveButtons();

  // رسم بياني أعمدة على Canvas من بيانات مضمّنة في الصفحة
  var chart = document.getElementById('chart');
  if (chart && window.CHART_DATA) {
    var draw = function () {
      var dpr = window.devicePixelRatio || 1;
      var w = chart.clientWidth, h = 260;
      chart.width = w * dpr; chart.height = h * dpr;
      var ctx = chart.getContext('2d');
      ctx.scale(dpr, dpr);
      var data = window.CHART_DATA; // [{label, appointments, revenue}]
      var maxAppt = Math.max.apply(null, data.map(function (d) { return d.appointments; }).concat([1]));
      var maxRev  = Math.max.apply(null, data.map(function (d) { return d.revenue; }).concat([1]));
      var pad = 34, plotH = h - pad - 26, slot = (w - pad * 2) / data.length;
      ctx.strokeStyle = '#dce7e9'; ctx.beginPath();
      ctx.moveTo(pad, 10); ctx.lineTo(pad, 10 + plotH); ctx.lineTo(w - pad, 10 + plotH); ctx.stroke();
      ctx.font = '12px Tahoma'; ctx.textAlign = 'center';
      data.forEach(function (d, i) {
        var cx = pad + slot * i + slot / 2;
        var bw = Math.min(22, slot / 3);
        // عمود المواعيد
        var ah = plotH * d.appointments / maxAppt;
        ctx.fillStyle = '#0e7c86';
        ctx.fillRect(cx - bw - 2, 10 + plotH - ah, bw, ah);
        ctx.fillStyle = '#0a5a62';
        ctx.fillText(d.appointments, cx - bw / 2 - 2, 6 + plotH - ah);
        // عمود الإيرادات
        var rh = plotH * d.revenue / maxRev;
        ctx.fillStyle = '#f0b429';
        ctx.fillRect(cx + 2, 10 + plotH - rh, bw, rh);
        ctx.fillStyle = '#7a5b00';
        ctx.fillText(d.revenue, cx + bw / 2 + 2, 6 + plotH - rh);
        // اسم اليوم
        ctx.fillStyle = '#64757a';
        ctx.fillText(d.label, cx, h - 8);
      });
      // مفتاح الرسم
      ctx.textAlign = 'right';
      ctx.fillStyle = '#0e7c86'; ctx.fillRect(w - pad - 150, 2, 12, 12);
      ctx.fillStyle = '#1d2b2e'; ctx.fillText('المواعيد', w - pad - 134, 12);
      ctx.fillStyle = '#f0b429'; ctx.fillRect(w - pad - 80, 2, 12, 12);
      ctx.fillStyle = '#1d2b2e'; ctx.fillText('الإيرادات', w - pad - 64, 12);
    };
    draw();
    window.addEventListener('resize', draw);
  }
});
