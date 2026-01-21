/*
 * QR‑code scanner for courier pick‑up confirmation.
 *
 * This script reuses the camera and decoding logic from the existing scan.js used
 * for warehouse reception.  When the courier clicks the "Сканировать" button on
 * a pick‑up task, the openCourierScanner() function is called with the
 * corresponding pickupId.  A modal window containing a camera preview is shown.
 * The camera stream is scanned continuously using jsQR.  Once a QR code is
 * decoded, the code and pickup identifier are sent via AJAX to
 * deliver/scan_confirm.php.  That endpoint updates the pick‑up record and
 * returns a JSON response.  On success, the modal is closed and the task card
 * is updated in place to reflect its new status.
 *
 * Зависимости загружаются по требованию (html5-qrcode и jsQR) при первом
 * нажатии на кнопку «Сканировать», чтобы не тянуть их при первоначальной
 * загрузке списка задач.
 */

let currentStream = null;
let scanning = false;
let videoElem, canvasElem, ctx;
let requestId;
let flashBtn;
let isFlashOn = false;

// Holds the ID of the pickup currently being scanned.  It is set when the
// scanner is opened via openCourierScanner().
let currentPickupId = null;

const scannerScripts = [
    'https://unpkg.com/html5-qrcode',
    'https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js'
];

const scriptPromises = new Map();
let scannerDepsPromise = null;

function loadExternalScript(src) {
    if (scriptPromises.has(src)) {
        return scriptPromises.get(src);
    }

    const existing = document.querySelector(`script[src="${src}"]`);
    if (existing) {
        const alreadyLoaded = existing.dataset.loaded === 'true' || existing.readyState === 'complete';
        const promise = alreadyLoaded
            ? Promise.resolve()
            : new Promise((resolve, reject) => {
                  existing.addEventListener('load', () => {
                      existing.dataset.loaded = 'true';
                      resolve();
                  }, { once: true });
                  existing.addEventListener('error', () => reject(new Error(`Не удалось загрузить ${src}`)), { once: true });
              });
        scriptPromises.set(src, promise);
        return promise;
    }

    const script = document.createElement('script');
    script.src = src;
    script.defer = true;
    script.dataset.dynamic = 'true';

    const promise = new Promise((resolve, reject) => {
        script.onload = () => {
            script.dataset.loaded = 'true';
            resolve();
        };
        script.onerror = () => reject(new Error(`Не удалось загрузить ${src}`));
    });

    document.head.appendChild(script);
    scriptPromises.set(src, promise);
    return promise;
}

function ensureScannerDependencies() {
    if (!scannerDepsPromise) {
        scannerDepsPromise = Promise.all(scannerScripts.map(loadExternalScript));
    }
    return scannerDepsPromise;
}

/**
 * Open the scanning modal for the specified pick‑up task.
 * Creates a modal overlay with a camera preview and starts scanning.
 *
 * @param {number|string} pickupId The ID of the pickup to confirm.
 */
function openCourierScanner(pickupId) {
    currentPickupId = pickupId;
    // Build overlay markup lazily.  If an overlay already exists, remove it.
    closeCourierScanner();
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay active';
    overlay.innerHTML = `
        <div class="modal-content" style="padding:20px; max-width:600px; background:#fff; border-radius:8px;">
            <h3 style="margin-top:0;">Сканирование QR‑кода для заявки #${pickupId}</h3>
            <div id="reader" style="position:relative;"></div>
            <button id="closeScan" style="margin-top:10px;">Закрыть</button>
        </div>
    `;
    document.body.appendChild(overlay);
    overlay.querySelector('#closeScan').addEventListener('click', () => {
        closeCourierScanner();
    });
    initScanner();
}

/**
 * Close the scanning modal and stop the camera stream.
 */
function closeCourierScanner() {
    stopScan();
    const overlay = document.querySelector('.modal-overlay.active');
    if (overlay) {
        overlay.remove();
    }
}

/**
 * Initialize camera elements and start scanning.
 * Reuses logic from the warehouse scanner (scan.js) to setup the video and canvas.
 */
async function initScanner() {
    // Reset previous scanning session if active.
    stopScan();
    scanning = false;
    // Prepare container for video and canvas.
    const readerContainer = document.getElementById('reader');
    if (!readerContainer) return;
    readerContainer.innerHTML = '';
    videoElem = document.createElement('video');
    canvasElem = document.createElement('canvas');
    canvasElem.width = 400;
    canvasElem.height = 300;
    canvasElem.style.display = 'none';
    ctx = canvasElem.getContext('2d');
    flashBtn = document.createElement('button');
    flashBtn.className = 'flash-btn';
    flashBtn.innerText = '🔦';
    flashBtn.onclick = toggleFlash;
    flashBtn.style.display = 'none';
    readerContainer.appendChild(videoElem);
    readerContainer.appendChild(canvasElem);
    readerContainer.appendChild(flashBtn);
    // Start scanning.
    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'environment' }
        });
        currentStream = stream;
        videoElem.srcObject = stream;
        videoElem.setAttribute('playsinline', true);
        await videoElem.play();
        checkTorchSupport(stream);
        scanning = true;
        requestId = requestAnimationFrame(scanLoop);
    } catch (err) {
        alert('Ошибка доступа к камере: ' + err.message);
        console.error('QR scanner: getUserMedia error:', err);
    }
}

/**
 * Stop scanning and release the camera.
 */
function stopScan() {
    scanning = false;
    if (requestId) cancelAnimationFrame(requestId);
    if (currentStream) {
        currentStream.getTracks().forEach(t => t.stop());
        currentStream = null;
    }
}

/**
 * Main loop: capture frame, attempt to decode QR code, and send result.
 */
function scanLoop() {
    if (!scanning) return;
    ctx.drawImage(videoElem, 0, 0, canvasElem.width, canvasElem.height);
    const imageData = ctx.getImageData(0, 0, canvasElem.width, canvasElem.height);
    try {
        const code = jsQR(imageData.data, canvasElem.width, canvasElem.height, {
            inversionAttempts: 'dontInvert'
        });
        if (code) {
            // QR code detected – send for confirmation.
            stopScan();
            handleQrResult(code.data);
        } else {
            requestId = requestAnimationFrame(scanLoop);
        }
    } catch (err) {
        console.error('QR scanner: jsQR error:', err);
        requestId = requestAnimationFrame(scanLoop);
    }
}

/**
 * Toggle device flashlight if available.
 */
async function toggleFlash() {
    if (!currentStream) return;
    const track = currentStream.getVideoTracks()[0];
    const capabilities = track.getCapabilities?.();
    if (capabilities?.torch) {
        await track.applyConstraints({ advanced: [{ torch: !isFlashOn }] });
        isFlashOn = !isFlashOn;
    }
}

/**
 * Show flash button when the device supports a torch.
 */
function checkTorchSupport(stream) {
    const track = stream.getVideoTracks()[0];
    const caps = track.getCapabilities?.();
    if (caps?.torch) flashBtn.style.display = 'flex';
}

/**
 * Send decoded QR code to server for confirmation.
 * Сервер возвращает лишь информацию о совпадении QR‑кода без
 * изменения статуса задания.
 *
 * @param {string} qrText The string content of the scanned QR code.
 */
async function handleQrResult(qrText) {
    if (!currentPickupId) {
        alert('Не указан идентификатор заявки.');
        return;
    }
    try {
        const response = await fetch('scan_confirm.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                pickup_id: currentPickupId,
                qr_code: qrText
            })
        });
        const result = await response.json();
        if (result && result.success) {
            showToast(result.message || 'Код подтверждён.', 'success');
            markPickupInTransit(currentPickupId);
            closeCourierScanner();
        } else {
            // If not successful, show error and restart scanning.
            showToast((result && result.message) || 'Код не совпадает. Попробуйте ещё раз.', 'error');
            // restart scanning
            initScanner();
        }
    } catch (err) {
        console.error('QR scanner: fetch error:', err);
        showToast('Ошибка отправки на сервер.', 'error');
        // restart scanning
        initScanner();
    }
}

function markPickupInTransit(pickupId) {
    if (!pickupId) return;
    const card = document.querySelector(`article#pickup_${pickupId}`);
    if (!card) return;

    card.classList.remove('card-new', 'card-taken', 'card-completed');
    if (!card.classList.contains('card')) {
        card.classList.add('card');
    }
    card.classList.add('card-own');

    const statusElem = card.querySelector('.pickup-status');
    if (statusElem) {
        statusElem.innerHTML = '<strong>Статус:</strong> В пути — ожидает сдачи на складе';
    }

    const actions = card.querySelector('.actions');
    if (actions) {
        const mapLinks = Array.from(actions.querySelectorAll('.btn.yandex, .btn.google'))
            .map(link => link.outerHTML)
            .join('');
        actions.innerHTML = `${mapLinks}<div class="hint">Груз уже в пути и ожидает сдачи на складе.</div>`;
    }
}

function showToast(message, type = 'info', duration = 4000) {
    if (!message) return;

    if (!document.getElementById('toast-styles')) {
        const style = document.createElement('style');
        style.id = 'toast-styles';
        style.textContent = `
            .toast-container { position: fixed; top: 20px; right: 20px; z-index: 2000; display: flex; flex-direction: column; gap: 8px; }
            .toast { min-width: 220px; padding: 12px 16px; border-radius: 6px; color: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.15); opacity: 0; transform: translateY(-10px); transition: opacity 0.3s ease, transform 0.3s ease; font-size: 14px; }
            .toast.visible { opacity: 1; transform: translateY(0); }
            .toast-info { background: #3b82f6; }
            .toast-success { background: #10b981; }
            .toast-error { background: #ef4444; }
        `;
        document.head.appendChild(style);
    }

    let container = document.querySelector('.toast-container');
    if (!container) {
        container = document.createElement('div');
        container.className = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.textContent = message;
    container.appendChild(toast);

    requestAnimationFrame(() => {
        toast.classList.add('visible');
    });

    setTimeout(() => {
        toast.classList.remove('visible');
        setTimeout(() => {
            toast.remove();
            if (!container.children.length) {
                container.remove();
            }
        }, 300);
    }, duration);
}

// Attach click handlers for scan buttons once DOM is loaded.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.btn.scan').forEach(btn => {
        btn.addEventListener('click', async event => {
            event.preventDefault();
            const pid = btn.dataset.pickupId;
            try {
                await ensureScannerDependencies();
                openCourierScanner(pid);
            } catch (err) {
                console.error('QR scanner: dependency load error:', err);
                showToast('Не удалось загрузить зависимости сканера. Попробуйте ещё раз.', 'error');
            }
        });
    });
});