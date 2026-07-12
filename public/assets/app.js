/* ============================================================
   TransitOps — Client-Side JS
   Modal control, AJAX actions, toasts, table search, charts
   ============================================================ */

// ======================== CSRF HELPER ========================
const CSRF_TOKEN = document.querySelector('meta[name="csrf"]')?.content
  || document.querySelector('input[name="csrf_token"]')?.value
  || '';

async function apiPost(url, data) {
  const fd = new FormData();
  for (const [k, v] of Object.entries(data)) fd.append(k, v);
  if (CSRF_TOKEN) fd.append('csrf_token', CSRF_TOKEN);
  const res = await fetch(url, { method: 'POST', body: fd });
  return res.json();
}

// ======================== TOAST ========================
function toast(message, type = 'info') {
  const container = document.getElementById('toastContainer');
  if (!container) return;
  const el = document.createElement('div');
  el.className = `toast toast-${type}`;
  const icons = { success: '✓', error: '✕', info: 'ℹ' };
  el.innerHTML = `<span>${icons[type] || '•'}</span> <span>${message}</span>`;
  container.appendChild(el);
  setTimeout(() => {
    el.style.opacity = '0';
    el.style.transform = 'translateX(16px)';
    el.style.transition = 'all .2s ease';
    setTimeout(() => el.remove(), 200);
  }, 3500);
}

// ======================== MODALS ========================
function openModal(id) {
  const overlay = document.getElementById(id);
  if (overlay) {
    overlay.classList.add('open');
    document.body.style.overflow = 'hidden';
    const firstInput = overlay.querySelector('input:not([type=hidden]), select, textarea');
    if (firstInput) setTimeout(() => firstInput.focus(), 100);
  }
}

function closeModal(id) {
  const overlay = document.getElementById(id);
  if (overlay) {
    overlay.classList.remove('open');
    document.body.style.overflow = '';
  }
}

// Close modal on overlay click
document.addEventListener('click', e => {
  if (e.target.classList.contains('modal-overlay')) {
    closeModal(e.target.id);
  }
});

// Close modal on Escape
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-overlay.open').forEach(m => closeModal(m.id));
  }
});

// ======================== TABLE SEARCH ========================
function initTableSearch(inputId, tableId) {
  const input = document.getElementById(inputId);
  const table = document.getElementById(tableId);
  if (!input || !table) return;

  input.addEventListener('input', () => {
    const q = input.value.toLowerCase();
    table.querySelectorAll('tbody tr').forEach(row => {
      row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
  });
}

// ======================== FILTER TABS ========================
function initFilterTabs(containerSel, targetAttr) {
  document.querySelectorAll(containerSel + ' .filter-tab').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll(containerSel + ' .filter-tab').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      const filter = btn.dataset.filter;
      document.querySelectorAll('[' + targetAttr + ']').forEach(row => {
        row.style.display = (!filter || filter === 'all' || row.getAttribute(targetAttr) === filter) ? '' : 'none';
      });
    });
  });
}

// ======================== TRIP ACTIONS ========================
function dispatchTrip(tripId, btn) {
  if (!confirm('Dispatch this trip? Vehicle and driver will be set to On Trip.')) return;
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner"></span>';
  apiPost(API_URL + '/api/trip_action.php', { action: 'dispatch', trip_id: tripId })
    .then(r => {
      if (r.ok) { toast(r.message, 'success'); setTimeout(() => location.reload(), 800); }
      else       { toast(r.message, 'error'); btn.disabled = false; btn.textContent = 'Dispatch'; }
    })
    .catch(() => { toast('Network error', 'error'); btn.disabled = false; btn.textContent = 'Dispatch'; });
}

function cancelTrip(tripId, btn) {
  if (!confirm('Cancel this trip? Resources will be restored.')) return;
  btn.disabled = true;
  apiPost(API_URL + '/api/trip_action.php', { action: 'cancel', trip_id: tripId })
    .then(r => {
      if (r.ok) { toast(r.message, 'success'); setTimeout(() => location.reload(), 800); }
      else       { toast(r.message, 'error'); btn.disabled = false; }
    })
    .catch(() => { toast('Network error', 'error'); btn.disabled = false; });
}

// Complete trip — opens a modal to collect odometer + fuel
function openCompleteModal(tripId) {
  document.getElementById('completeTripId').value = tripId;
  openModal('completeModal');
}

function submitCompleteTrip() {
  const tripId    = document.getElementById('completeTripId').value;
  const odometer  = document.getElementById('finalOdometer').value;
  const fuel      = document.getElementById('fuelConsumed').value;
  if (!odometer || !fuel) { toast('Please fill in all fields', 'error'); return; }
  const btn = document.getElementById('completeTripBtn');
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner"></span> Saving…';
  apiPost(API_URL + '/api/trip_action.php', {
    action: 'complete', trip_id: tripId,
    final_odometer: odometer, fuel_consumed: fuel
  }).then(r => {
    if (r.ok) { toast(r.message, 'success'); setTimeout(() => location.reload(), 800); }
    else       { toast(r.message, 'error'); btn.disabled = false; btn.textContent = 'Complete Trip'; }
  }).catch(() => { toast('Network error', 'error'); btn.disabled = false; btn.textContent = 'Complete Trip'; });
}

// ======================== MAINTENANCE ACTIONS ========================
function closeMaintenance(logId, btn) {
  if (!confirm('Close this maintenance log? Vehicle will be set back to Available.')) return;
  btn.disabled = true;
  apiPost(API_URL + '/api/maintenance_action.php', { action: 'close', log_id: logId })
    .then(r => {
      if (r.ok) { toast(r.message, 'success'); setTimeout(() => location.reload(), 800); }
      else       { toast(r.message, 'error'); btn.disabled = false; }
    })
    .catch(() => { toast('Network error', 'error'); btn.disabled = false; });
}

// ======================== AUTO-DISMISS FLASH ========================
document.addEventListener('DOMContentLoaded', () => {
  const flash = document.getElementById('flashMsg');
  if (flash) setTimeout(() => {
    flash.style.opacity = '0';
    flash.style.transition = 'opacity .3s';
    setTimeout(() => flash.remove(), 300);
  }, 4000);
});

// ======================== CHARTS (Reports page) ========================
function initReportCharts(efficiencyData, costData) {
  const chartDefaults = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
      x: { ticks: { color: '#888', font: { size: 11 } }, grid: { color: '#222' } },
      y: { ticks: { color: '#888', font: { size: 11 } }, grid: { color: '#222' } }
    }
  };

  // Fuel Efficiency
  const effCtx = document.getElementById('efficiencyChart');
  if (effCtx && efficiencyData) {
    new Chart(effCtx, {
      type: 'bar',
      data: {
        labels: efficiencyData.map(d => d.reg_number),
        datasets: [{
          label: 'km/L',
          data: efficiencyData.map(d => d.km_per_litre),
          backgroundColor: 'rgba(232,149,26,.7)',
          borderColor: '#e8951a',
          borderWidth: 1,
          borderRadius: 4,
        }]
      },
      options: { ...chartDefaults, plugins: { legend: { display: false }, tooltip: { callbacks: { label: ctx => ctx.raw + ' km/L' } } } }
    });
  }

  // Operational Cost
  const costCtx = document.getElementById('costChart');
  if (costCtx && costData) {
    new Chart(costCtx, {
      type: 'bar',
      data: {
        labels: costData.map(d => d.reg_number),
        datasets: [
          { label: 'Fuel Cost',        data: costData.map(d => d.fuel_cost),  backgroundColor: 'rgba(74,144,217,.7)', borderColor: '#4a90d9', borderWidth: 1, borderRadius: 4 },
          { label: 'Maintenance Cost', data: costData.map(d => d.maint_cost), backgroundColor: 'rgba(232,149,26,.7)', borderColor: '#e8951a', borderWidth: 1, borderRadius: 4 },
        ]
      },
      options: {
        ...chartDefaults,
        plugins: {
          legend: {
            display: true,
            labels: { color: '#888', font: { size: 11 }, boxWidth: 12 }
          }
        }
      }
    });
  }
}

// Expose API_URL global (set inline by PHP pages)
window.API_URL = window.API_URL || '';
