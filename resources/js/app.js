const toggle = document.getElementById('navigation-toggle');
const sidebar = document.getElementById('sidebar');
toggle?.addEventListener('click', () => {
    const expanded = toggle.getAttribute('aria-expanded') === 'true';
    toggle.setAttribute('aria-expanded', String(!expanded));
    sidebar.classList.toggle('hidden', expanded);
});

document.querySelectorAll('[data-lines-form]').forEach((form) => {
    let nextIndex = Math.max(-1, ...Array.from(form.querySelectorAll('[data-lines] [name]'), (input) => Number(input.name.match(/\[(\d+)\]/)?.[1] ?? -1))) + 1;
    form.querySelector('[data-add-line]').addEventListener('click', () => {
        const markup = form.querySelector('[data-line-template]').innerHTML.replaceAll('__INDEX__', String(nextIndex++));
        form.querySelector('[data-lines]').insertAdjacentHTML('beforeend', markup);
    });
    form.addEventListener('click', (event) => {
        if (event.target.closest('[data-remove-line]') && form.querySelectorAll('[data-lines] [data-line]').length > 1) {
            event.target.closest('[data-line]').remove();
        }
    });
});


document.getElementById('print-qr')?.addEventListener('click', () => window.print());
let scannerControls;
const scanMessage = document.getElementById('scan-message');
document.getElementById('start-scanner')?.addEventListener('click', async () => {
    scannerControls?.stop();
    try {
        const { BrowserQRCodeReader } = await import('@zxing/browser');
        const reader = new BrowserQRCodeReader();
        scannerControls = await reader.decodeFromConstraints({video: {facingMode: {ideal: 'environment'}}, audio: false}, 'qr-video', (result, error, controls) => {
            if (result) {
                controls.stop();
                document.getElementById('qr-code').value = result.getText();
                document.getElementById('qr-form').requestSubmit();
            }
        });
        scanMessage.textContent = 'Point the camera at a warehouse QR code.';
    } catch (error) { scanMessage.textContent = 'Camera unavailable. Allow camera access over HTTPS, or use manual entry.'; }
});
document.getElementById('stop-scanner')?.addEventListener('click', () => {scannerControls?.stop(); scanMessage.textContent = 'Camera stopped.';});
window.addEventListener('pagehide', () => scannerControls?.stop());


const sensorCharts = document.getElementById('sensor-charts');
if (sensorCharts) {
    import('chart.js/auto').then(({ default: Chart }) => {
    const readings = JSON.parse(sensorCharts.dataset.readings);
    for (const [key, label, color] of [['temperature', 'Temperature °C', '#2563eb'], ['humidity', 'Humidity % RH', '#059669']]) {
        new Chart(document.getElementById(`${key}-chart`), {type: 'line', data: {
            labels: readings.map(r => `${r.recorded_at} · ${r.device_id} (${r.source})`),
            datasets: [{label, data: readings.map(r => Number(r[key])), borderColor: color, tension: 0.2}]
        }, options: {responsive: true, scales: {x: {ticks: {display: false}}, y: {title: {display: true, text: label}}}}});
    }
    });
}
