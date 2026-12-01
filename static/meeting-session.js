(() => {
  for (const form of document.querySelectorAll('[data-vwppv-session-form]')) {
    const fields = form.elements;
    const schedule = form.querySelector('[data-vwppv-schedule]');
    if (!schedule) continue;
    const update = () => {
      const reserved = fields.timing.value === 'scheduled';
      schedule.hidden = !reserved;
      fields.starts.required = reserved;
      const unlimited = fields.duration_mode.querySelector('[value=unlimited]');
      if (reserved && fields.duration_mode.value === 'unlimited') fields.duration_mode.value = 'fixed';
      unlimited.disabled = reserved;
      fields.minutes.required = reserved || fields.duration_mode.value === 'fixed';
      fields.minutes.closest('p').hidden = !fields.minutes.required;
      fields.seats.max = fields.interface.value === 'conference' ? '7' : '1';
      if (Number(fields.seats.value) > Number(fields.seats.max)) fields.seats.value = fields.seats.max;
    };
    for (const field of [fields.timing, fields.interface, fields.duration_mode]) field.addEventListener('change', update);
    update();
  }

  const lease = document.getElementById('vwppv-meeting-lease');
  if (!lease) return;
  const { url, room, nonce, target } = lease.dataset;
  let active = true;
  let running = false;
  let watchdog;
  const close = () => { if (active) window.location.replace(target); };

  async function check() {
    if (!active || running) return;
    running = true;
    try {
      const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        signal: AbortSignal.timeout(3000),
        body: new URLSearchParams({ action: 'vwppv_meeting_status', room, nonce }),
      });
      if (!response.ok || !(await response.json()).success) throw new Error('Session authorization ended');
      if (active) {
        window.clearTimeout(watchdog);
        watchdog = window.setTimeout(close, 5000);
      }
    } catch {
      close();
    } finally {
      running = false;
    }
  }

  watchdog = window.setTimeout(close, 5000);
  window.setInterval(check, 2000);
  document.addEventListener('visibilitychange', check);
  window.addEventListener('pagehide', () => {
    active = false;
    window.clearTimeout(watchdog);
  });
  window.addEventListener('pageshow', () => {
    active = true;
    window.clearTimeout(watchdog);
    watchdog = window.setTimeout(close, 5000);
    check();
  });
  check();
})();
