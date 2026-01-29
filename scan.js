// scan.js
let currentStream = null;
let useFrontCamera = false;
let scanning = false;
let requestId;
let videoElem, canvasElem, ctx;
let flashBtn;
let isFlashOn = false;
let scannerBusy = false;

function escapeHtml(value) {
    if (value === null || value === undefined) {
        return '';
    }
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// Функция для показа toast-уведомлений
function showToast(message, type = 'info') {
    // Удаляем предыдущий toast, если есть
    const existingToast = document.querySelector('.receiver-toast');
    if (existingToast) {
        existingToast.remove();
    }

    const toast = document.createElement('div');
    toast.className = `receiver-toast receiver-toast--${type}`;
    toast.textContent = message;
    
    document.body.appendChild(toast);
    
    // Анимация появления
    setTimeout(() => {
        toast.classList.add('receiver-toast--show');
    }, 10);
    
    // Автоматическое скрытие через 3 секунды
    setTimeout(() => {
        toast.classList.remove('receiver-toast--show');
        setTimeout(() => {
            if (toast.parentNode) {
                toast.remove();
            }
        }, 300);
    }, 3000);
}

function logQrEvent(event, details = {}) {
    try {
        // Определяем базовый путь: более точная проверка для /receiver/
        const isReceiverPage = /\/receiver\//.test(window.location.pathname);
        const basePath = isReceiverPage ? '../' : '';
        fetch(basePath + 'log_qr_scan.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                event,
                details: {
                    ...details,
                    timestamp: new Date().toISOString(),
                    userAgent: navigator.userAgent
                }
            })
        });
        
        // Дополнительно логируем в новую систему логов для receiver
        if (isReceiverPage && (typeof window.logReceiverEvent === 'function' || typeof logReceiverEvent === 'function')) {
            const logFn = window.logReceiverEvent || logReceiverEvent;
            const eventTypeMap = {
                'QR_FOUND': 'success',
                'QR_NOT_FOUND': 'info',
                'GETUSERMEDIA_SUCCESS': 'success',
                'GETUSERMEDIA_ERROR': 'error',
                'FETCH_RECEPTION_START': 'info',
                'FETCH_RECEPTION_SUCCESS': 'success',
                'FETCH_RECEPTION_ERROR': 'error',
                'SUBMIT_RECEPTION_START': 'info',
                'SUBMIT_RECEPTION_SUCCESS': 'success',
                'SUBMIT_RECEPTION_ERROR': 'error'
            };
            
            const eventType = eventTypeMap[event] || 'info';
            logFn('qr', eventType, `QR: ${event}`, {
                request_data: details
            }).catch(() => {}); // Игнорируем ошибки логирования
        }
    } catch (err) {
        console.warn("Не удалось записать лог:", err);
    }
}

function normalizePaymentTypeValue(value) {
    const raw = typeof value === 'string' ? value.trim() : '';
    if (!raw) return '';
    const lower = raw.toLowerCase();
    if (['cash', 'наличные'].includes(lower)) return 'cash';
    if (['sbp', 'сбп'].includes(lower)) return 'sbp';
    if (['debt', 'долг'].includes(lower)) return 'debt';
    return '';
}

async function initScanner() {
    console.log('🔍 [SCANNER] initScanner() вызван');
    logQrEvent('INIT_SCANNER_START', {
        userAgent: navigator.userAgent,
        platform: navigator.platform,
        protocol: location.protocol,
        hostname: location.hostname,
        pathname: location.pathname
    });
    
    if (scannerBusy) {
        console.warn('⚠️ [SCANNER] Сканер уже занят, пропускаем инициализацию');
        logQrEvent('SKIP_INIT_BUSY');
        return;
    }
    scannerBusy = true;
    console.log('✅ [SCANNER] scannerBusy установлен в true');
    
    const readerContainer = document.getElementById('reader');
    if (!readerContainer) {
        console.error("❌ [SCANNER] Элемент #reader не найден в DOM");
        logQrEvent('ERROR_READER_NOT_FOUND', {
            availableIds: Array.from(document.querySelectorAll('[id]')).map(el => el.id)
        });
        alert('Ошибка: элемент сканера не найден');
        scannerBusy = false;
        return;
    }
    console.log('✅ [SCANNER] Элемент #reader найден');
    
    // Проверяем, что jsQR загружен
    if (typeof jsQR === 'undefined') {
        console.error("❌ [SCANNER] jsQR не загружен (typeof jsQR =", typeof jsQR, ")");
        logQrEvent('ERROR_JSQR_NOT_LOADED', {
            jsQRType: typeof jsQR,
            scripts: Array.from(document.querySelectorAll('script[src]')).map(s => s.src)
        });
        alert('Ошибка: библиотека jsQR не загружена. Проверьте подключение скрипта.');
        scannerBusy = false;
        return;
    }
    console.log('✅ [SCANNER] jsQR загружен, версия:', jsQR.version || 'неизвестна');
    
    // Проверяем поддержку getUserMedia
    const hasMediaDevices = !!navigator.mediaDevices;
    const hasGetUserMedia = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
    const hasLegacyGetUserMedia = !!(navigator.getUserMedia || navigator.webkitGetUserMedia || navigator.mozGetUserMedia);
    
    console.log('🔍 [SCANNER] Проверка поддержки камеры:', {
        hasMediaDevices,
        hasGetUserMedia,
        hasLegacyGetUserMedia
    });
    
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        console.error('❌ [SCANNER] getUserMedia не поддерживается');
        logQrEvent('ERROR_GETUSERMEDIA_NOT_SUPPORTED', {
            hasMediaDevices,
            hasGetUserMedia,
            hasLegacyGetUserMedia,
            userAgent: navigator.userAgent
        });
        alert('❌ Ваш браузер не поддерживает доступ к камере. Пожалуйста, используйте современный браузер (Chrome, Safari, Firefox).');
        scannerBusy = false;
        return;
    }
    console.log('✅ [SCANNER] getUserMedia поддерживается');
    
    // Проверяем HTTPS (кроме localhost)
    const isSecure = location.protocol === 'https:' || 
                     location.hostname === 'localhost' || 
                     location.hostname === '127.0.0.1' ||
                     location.hostname === '[::1]';
    console.log('🔍 [SCANNER] Проверка безопасности:', {
        protocol: location.protocol,
        hostname: location.hostname,
        isSecure
    });
    
    if (!isSecure) {
        console.error('❌ [SCANNER] Требуется HTTPS, текущий протокол:', location.protocol);
        logQrEvent('ERROR_HTTPS_REQUIRED', {
            protocol: location.protocol,
            hostname: location.hostname
        });
        alert('⚠️ Для работы сканера требуется HTTPS соединение. Пожалуйста, откройте сайт через https://');
        scannerBusy = false;
        return;
    }
    console.log('✅ [SCANNER] HTTPS проверка пройдена');
    
    readerContainer.innerHTML = '';
    console.log('✅ [SCANNER] Контейнер очищен');
    
    videoElem = document.createElement('video');
    // КРИТИЧНО для мобильных устройств
    videoElem.setAttribute('playsinline', true);
    videoElem.setAttribute('autoplay', true);
    videoElem.muted = true;
    videoElem.playsInline = true; // Для iOS
    console.log('✅ [SCANNER] video элемент создан с атрибутами:', {
        playsinline: videoElem.getAttribute('playsinline'),
        autoplay: videoElem.getAttribute('autoplay'),
        muted: videoElem.muted,
        playsInline: videoElem.playsInline
    });
    
    canvasElem = document.createElement('canvas');
    canvasElem.width = 400;
    canvasElem.height = 300;
    canvasElem.style.display = 'none';
    ctx = canvasElem.getContext('2d');
    console.log('✅ [SCANNER] canvas элемент создан, размеры:', {
        width: canvasElem.width,
        height: canvasElem.height
    });

    flashBtn = document.createElement('button');
    flashBtn.className = 'flash-btn';
    flashBtn.innerText = '🔦';
    flashBtn.onclick = toggleFlash;
    flashBtn.style.display = 'none';
    console.log('✅ [SCANNER] flashBtn создан');

    readerContainer.appendChild(videoElem);
    readerContainer.appendChild(canvasElem);
    readerContainer.appendChild(flashBtn);
    console.log('✅ [SCANNER] Элементы добавлены в DOM');

    useFrontCamera = false;
    logQrEvent('INIT_SCANNER_COMPLETE', {
        useFrontCamera,
        videoCreated: !!videoElem,
        canvasCreated: !!canvasElem
    });
    
    console.log('🚀 [SCANNER] Запускаем startScan()...');
    try {
        await startScan();
        console.log('✅ [SCANNER] startScan() завершен успешно');
    } catch (error) {
        console.error('❌ [SCANNER] Ошибка в startScan():', error);
        logQrEvent('ERROR_STARTSCAN_FAILED', {
            error: error.message,
            name: error.name,
            stack: error.stack
        });
    } finally {
        scannerBusy = false;
        console.log('✅ [SCANNER] scannerBusy установлен в false');
    }
}

async function startScan() {
    console.log('🔍 [SCANNER] startScan() вызван');
    logQrEvent('START_SCAN_START', {
        useFrontCamera,
        videoElemExists: !!videoElem,
        canvasElemExists: !!canvasElem
    });
    
    stopScan();
    scanning = true;
    console.log('✅ [SCANNER] scanning установлен в true');
    
    try {
        const constraints = {
            video: { 
                facingMode: useFrontCamera ? 'user' : 'environment',
                width: { ideal: 1280 },
                height: { ideal: 720 }
            }
        };
        console.log('📹 [SCANNER] Запрашиваем доступ к камере с параметрами:', constraints);
        logQrEvent('GETUSERMEDIA_REQUEST', constraints);
        
        const stream = await navigator.mediaDevices.getUserMedia(constraints);
        console.log('✅ [SCANNER] getUserMedia успешно, stream получен:', {
            id: stream.id,
            active: stream.active,
            tracks: stream.getTracks().map(t => ({
                kind: t.kind,
                enabled: t.enabled,
                readyState: t.readyState,
                settings: t.getSettings()
            }))
        });
        logQrEvent('GETUSERMEDIA_SUCCESS', {
            streamId: stream.id,
            active: stream.active,
            tracksCount: stream.getTracks().length
        });
        
        currentStream = stream;
        videoElem.srcObject = stream;
        console.log('✅ [SCANNER] srcObject установлен');
        
        videoElem.setAttribute('playsinline', true);
        videoElem.muted = true;
        console.log('✅ [SCANNER] Атрибуты video обновлены');
        
        // Ждем загрузки метаданных для синхронизации размеров
        console.log('⏳ [SCANNER] Ожидаем загрузки метаданных видео...');
        await new Promise((resolve, reject) => {
            const timeout = setTimeout(() => {
                console.error('❌ [SCANNER] Таймаут загрузки метаданных видео (5 секунд)');
                logQrEvent('ERROR_VIDEO_METADATA_TIMEOUT', {
                    videoReadyState: videoElem.readyState,
                    videoWidth: videoElem.videoWidth,
                    videoHeight: videoElem.videoHeight
                });
                reject(new Error('Таймаут загрузки видео'));
            }, 5000);
            
            videoElem.onloadedmetadata = () => {
                clearTimeout(timeout);
                console.log('✅ [SCANNER] Метаданные видео загружены:', {
                    videoWidth: videoElem.videoWidth,
                    videoHeight: videoElem.videoHeight,
                    readyState: videoElem.readyState
                });
                
                // Синхронизируем размеры canvas с реальным видео
                if (videoElem.videoWidth && videoElem.videoHeight) {
                    const oldWidth = canvasElem.width;
                    const oldHeight = canvasElem.height;
                    canvasElem.width = videoElem.videoWidth;
                    canvasElem.height = videoElem.videoHeight;
                    console.log('✅ [SCANNER] Размеры canvas синхронизированы:', {
                        old: { width: oldWidth, height: oldHeight },
                        new: { width: canvasElem.width, height: canvasElem.height }
                    });
                    logQrEvent('CANVAS_SYNCED', {
                        oldWidth,
                        oldHeight,
                        newWidth: canvasElem.width,
                        newHeight: canvasElem.height
                    });
                } else {
                    console.warn('⚠️ [SCANNER] videoWidth или videoHeight равны 0');
                }
                resolve();
            };
            
            videoElem.onerror = (e) => {
                clearTimeout(timeout);
                console.error('❌ [SCANNER] Ошибка загрузки видео:', e);
                logQrEvent('ERROR_VIDEO_LOAD', {
                    error: e.message || 'Неизвестная ошибка',
                    code: e.code,
                    readyState: videoElem.readyState
                });
                reject(new Error('Ошибка загрузки видео: ' + (e.message || 'Неизвестная ошибка')));
            };
        });
        
        console.log('▶️ [SCANNER] Запускаем воспроизведение видео...');
        await videoElem.play();
        console.log('✅ [SCANNER] Видео воспроизводится, readyState:', videoElem.readyState);
        logQrEvent('VIDEO_PLAYING', {
            readyState: videoElem.readyState,
            paused: videoElem.paused,
            muted: videoElem.muted
        });
        
        checkTorchSupport(stream);
        requestId = requestAnimationFrame(scanLoop);
        console.log('✅ [SCANNER] scanLoop запущен, requestId:', requestId);
        logQrEvent('CAMERA_STARTED', { 
            facingMode: useFrontCamera ? 'user' : 'environment',
            requestId,
            videoWidth: videoElem.videoWidth,
            videoHeight: videoElem.videoHeight
        });
    } catch (err) {
        // Улучшенная обработка ошибок с понятными сообщениями
        let errorMessage = 'Ошибка доступа к камере';
        if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
            errorMessage = '❌ Доступ к камере запрещен.\n\nРазрешите доступ к камере в настройках браузера:\n• iOS Safari: Настройки → Safari → Камера\n• Android Chrome: Настройки → Разрешения → Камера\n• Или нажмите на иконку замка в адресной строке';
        } else if (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError') {
            errorMessage = '❌ Камера не найдена.\n\nУбедитесь, что:\n• Камера подключена и работает\n• Другие приложения не используют камеру';
        } else if (err.name === 'NotReadableError' || err.name === 'TrackStartError') {
            errorMessage = '❌ Камера уже используется.\n\nЗакройте другие приложения, использующие камеру, и попробуйте снова.';
        } else if (err.name === 'OverconstrainedError' || err.name === 'ConstraintNotSatisfiedError') {
            errorMessage = '❌ Камера не поддерживает требуемые параметры.\n\nПопробуйте использовать другую камеру или обновить браузер.';
        } else if (err.message && err.message.includes('Таймаут')) {
            errorMessage = '❌ Превышено время ожидания загрузки камеры.\n\nПопробуйте перезагрузить страницу.';
        } else {
            errorMessage = `❌ Ошибка доступа к камере: ${err.message || err.name || 'Неизвестная ошибка'}\n\nПроверьте консоль браузера для подробностей.`;
        }
        
        alert(errorMessage);
        console.error("❌ [SCANNER] Детали ошибки getUserMedia:", {
            name: err.name,
            message: err.message,
            stack: err.stack,
            constraint: err.constraint
        });
        logQrEvent('CAMERA_ERROR', { 
            error: err.message, 
            name: err.name,
            constraint: err.constraint,
            stack: err.stack?.substring(0, 500) // Ограничиваем длину стека
        });
        scanning = false;
        scannerBusy = false;
    }
}

function stopScan() {
    scanning = false;
    scannerBusy = false;
    if (requestId) cancelAnimationFrame(requestId);
    if (currentStream) {
        currentStream.getTracks().forEach(t => t.stop());
        currentStream = null;
    }
}

// Глобальные функции для запуска/остановки сканера (используются в receiver/index.php)
function startScanner() {
    if (typeof initScanner === 'function') {
        initScanner();
    } else {
        console.error("❌ initScanner() не найден — проверь подключение scan.js");
    }
}

function stopScanner() {
    if (typeof stopScan === 'function') {
        stopScan();
        console.log("⛔ Сканер остановлен вручную");
    } else {
        console.error("❌ stopScan() не найден — проверь подключение scan.js");
    }
}

let scanLoopIteration = 0;
let lastLogTime = 0;

function scanLoop() {
    scanLoopIteration++;
    
    // Логируем каждые 60 кадров (примерно раз в секунду при 60 FPS)
    const now = Date.now();
    if (now - lastLogTime > 1000) {
        console.log('🔄 [SCANNER] scanLoop итерация:', scanLoopIteration, {
            scanning,
            videoReadyState: videoElem?.readyState,
            videoPaused: videoElem?.paused,
            canvasWidth: canvasElem?.width,
            canvasHeight: canvasElem?.height
        });
        lastLogTime = now;
    }
    
    if (!scanning) {
        console.log('⛔ [SCANNER] scanLoop остановлен (scanning = false)');
        return;
    }
    
    if (!videoElem || !ctx || !canvasElem) {
        console.error('❌ [SCANNER] Элементы не инициализированы в scanLoop:', {
            videoElem: !!videoElem,
            ctx: !!ctx,
            canvasElem: !!canvasElem
        });
        logQrEvent('ERROR_SCANLOOP_ELEMENTS_MISSING', {
            videoElem: !!videoElem,
            ctx: !!ctx,
            canvasElem: !!canvasElem
        });
        return;
    }
    
    try {
        ctx.drawImage(videoElem, 0, 0, canvasElem.width, canvasElem.height);
        const imageData = ctx.getImageData(0, 0, canvasElem.width, canvasElem.height);

        try {
            const code = jsQR(imageData.data, canvasElem.width, canvasElem.height, {
                inversionAttempts: 'dontInvert'
            });

            if (code) {
                console.log("✅ [SCANNER] QR найден:", code.data);
                logQrEvent('QR_FOUND', { 
                    value: code.data,
                    iteration: scanLoopIteration,
                    canvasSize: { width: canvasElem.width, height: canvasElem.height }
                });
                stopScan();
                // Показываем toast-уведомление о успешном сканировании
                showToast('✅ QR-код распознан! Загрузка данных...', 'success');
                fetchReceptionInfo(code.data);
            } else {
                // Логируем только каждые 300 итераций (примерно раз в 5 секунд)
                if (scanLoopIteration % 300 === 0) {
                    logQrEvent('QR_NOT_FOUND', { iteration: scanLoopIteration });
                }
                requestId = requestAnimationFrame(scanLoop);
            }
        } catch (err) {
            console.error("❌ [SCANNER] Ошибка jsQR:", err);
            logQrEvent('JSQR_ERROR', { 
                error: err.message,
                name: err.name,
                iteration: scanLoopIteration
            });
            // ВАЖНО: продолжаем сканирование даже при ошибке
            if (scanning) {
                requestId = requestAnimationFrame(scanLoop);
            }
        }
    } catch (err) {
        console.error("❌ [SCANNER] Ошибка drawImage:", err);
        logQrEvent('ERROR_DRAWIMAGE', {
            error: err.message,
            name: err.name,
            iteration: scanLoopIteration,
            videoReadyState: videoElem?.readyState
        });
        // Пытаемся продолжить
        if (scanning) {
            requestId = requestAnimationFrame(scanLoop);
        }
    }
}

async function toggleFlash() {
    if (!currentStream) return;
    const track = currentStream.getVideoTracks()[0];
    const capabilities = track.getCapabilities?.();
    if (capabilities?.torch) {
        await track.applyConstraints({ advanced: [{ torch: !isFlashOn }] });
        isFlashOn = !isFlashOn;
    }
}

function checkTorchSupport(stream) {
    const track = stream.getVideoTracks()[0];
    const caps  = track.getCapabilities?.();
    if (caps?.torch) flashBtn.style.display = 'flex';
}

// Вспомогательные функции форматирования
function formatPhone(phone) {
    if (!phone || phone === '—') return '—';
    const cleaned = phone.replace(/\D/g, '');
    if (cleaned.length === 11 && cleaned.startsWith('7')) {
        return `+7 (${cleaned.slice(1, 4)}) ${cleaned.slice(4, 7)}-${cleaned.slice(7, 9)}-${cleaned.slice(9)}`;
    } else if (cleaned.length === 10) {
        return `+7 (${cleaned.slice(0, 3)}) ${cleaned.slice(3, 6)}-${cleaned.slice(6, 8)}-${cleaned.slice(8)}`;
    }
    return phone;
}

function maskPhone(phone) {
    if (!phone || phone === '—') return '—';
    const cleaned = phone.replace(/\D/g, '');
    if (cleaned.length === 11 && cleaned.startsWith('7')) {
        return '+7***********';
    } else if (cleaned.length === 10) {
        return '+7**********';
    }
    return '+7***********';
}

function formatDate(dateString) {
    if (!dateString || dateString === '—') return '—';
    try {
        const date = new Date(dateString);
        if (isNaN(date.getTime())) return dateString;
        return date.toLocaleDateString('ru-RU', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric'
        });
    } catch (e) {
        return dateString;
    }
}

function formatFullName(firstName, lastName, middleName) {
    const parts = [];
    if (lastName) parts.push(lastName);
    if (firstName) parts.push(firstName);
    // Отчество не включаем - только фамилия и имя
    return parts.length > 0 ? parts.join(' ') : '—';
}

function formatMarketplaces(isWildberries, isOzon) {
    const marketplaces = [];
    if (isWildberries) marketplaces.push('WB');
    if (isOzon) marketplaces.push('Ozon');
    return marketplaces.length > 0 ? marketplaces.join('/') : '—';
}

async function fetchReceptionInfo(qrText) {
    logQrEvent('FETCH_RECEPTION_START', { qrText });
    try {
        // Определяем базовый путь: более точная проверка для /receiver/
        const isReceiverPage = /\/receiver\//.test(window.location.pathname);
        const basePath = isReceiverPage ? '../' : '';
        const res = await fetch(basePath + 'qr_lookup.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ qr_code: qrText })
        });
        const result = await res.json();
        logQrEvent('FETCH_RECEPTION_RESULT', { response: result });

        if (!result.success) {
            const errorMessage = result.error || result.message || "Ошибка QR";
            showToast(errorMessage, 'error');
            return;
        }
        // Показываем уведомление о загрузке данных
        showToast('📦 Заказ найден! Открываем...', 'success');
        await showReceptionModal(result.data, qrText);
    } catch (e) {
        console.error("❌ Ошибка fetchReceptionInfo:", e);
        logQrEvent('FETCH_RECEPTION_ERROR', { error: e.message });
        showToast('❌ Ошибка при подключении', 'error');
    }
}
async function showReceptionModal(data, qrText) {
    // Определяем базовый путь: более точная проверка для /receiver/
    const isReceiverPage = /\/receiver\//.test(window.location.pathname);
    const basePath = isReceiverPage ? '../' : '';
    
    const paymentTypeLabels = {
        cash: 'Наличные',
        sbp: 'СБП',
        debt: 'Долг'
    };

    let preferredType = '';
    let preferredAmount = '';
    const safeComment = escapeHtml(data.comment ?? '');
    const packagingTypeRaw = typeof data.packaging_type === 'string' && data.packaging_type !== ''
        ? data.packaging_type
        : 'Box';
    const packagingTypeLower = packagingTypeRaw.toLowerCase();
    const hasNonStandardBoxes = Boolean(data.has_nonstandard_boxes);
    const quantityLabel = packagingTypeLower === 'pallet' ? 'Паллеты' : 'Короба';
    const initialBoxes = Number.isFinite(Number(data.boxes)) && Number(data.boxes) > 0
        ? Number(data.boxes)
        : 1;
    const discountParsed = Number.parseFloat(data.discount_per_box);
    const discountPerBox = Number.isFinite(discountParsed) ? discountParsed : 0;
    try {
        const prefRes = await fetch(basePath + 'get_preferred_payment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ order_id: data.order_id })
        });
        const prefData = await prefRes.json();
        if (prefData.success) {
            preferredType = prefData.payment_type || '';
            preferredAmount = prefData.payment ?? '';
        }
    } catch (err) {
        console.warn('Не удалось получить предпочтительный способ оплаты', err);
    }

    const labelPrintData = {
        orderId: data.order_id,
        receiverName: 'Менеджер',
        sender: data.sender || '—',
        phone: data.sender_phone || '—',
        deliveryDate: data.delivery_date || '—',
        boxCount: initialBoxes,
        qrCode: qrText,
        city: data.city || '—',
        warehouses: data.warehouses || '—'
    };

    const preferredFromOrder = normalizePaymentTypeValue(data.payment_type);
    const normalizedPreferredType = normalizePaymentTypeValue(preferredType || preferredFromOrder);
    const paymentDisplayLabel = paymentTypeLabels[normalizedPreferredType] || '—';
    const paymentStatusRaw = typeof data.payment_status === 'string' ? data.payment_status.toLowerCase() : '';
    const cashPaidInitial = data.cash_paid === true || data.cash_paid === 1;
    const sbpExternalId = data.sbp_external_id || '';
    const isCashTypeInitial = normalizedPreferredType === 'cash';
    const isSbpTypeInitial = normalizedPreferredType === 'sbp';
    const isDebtTypeInitial = normalizedPreferredType === 'debt';
    let paymentStatusValue = paymentStatusRaw === 'paid' ? 'paid' : (paymentStatusRaw === 'debt' ? 'debt' : 'unpaid');
    let cashPaid = isCashTypeInitial && (cashPaidInitial || paymentStatusValue === 'paid');

    if (isCashTypeInitial && cashPaid) {
        paymentStatusValue = 'paid';
    }

    // Обработка статуса заказа и возможности изменения приёмки
    const orderStatus = data.order_status || '';
    const receptionProcessed = data.reception_processed === true;
    const isConfirmed = orderStatus === 'Готов к отправке';
    const isRejected = orderStatus === 'Отклонён';
    
    // Разрешаем приёмку даже если не оплачено - убрали проверку на оплату
    // Блокируем только если заказ уже подтверждён
    const confirmDisabledInitial = isConfirmed;
    // Блокируем кнопку "Отклонить" если статус "Готов к отправке" или если статус "Отклонён" и приёмка уже обработана
    const rejectDisabledInitial = isConfirmed || (isRejected && receptionProcessed);

    // Форматируем данные для отображения
    const formattedOrderDate = formatDate(data.order_date);
    const formattedAcceptDate = formatDate(data.accept_date);
    const formattedPhone = formatPhone(data.sender_phone);
    const formattedFullName = formatFullName(data.client_first_name, data.client_last_name, data.client_middle_name);
    const formattedMarketplaces = formatMarketplaces(data.marketplace_wildberries, data.marketplace_ozon);
    const shipmentTypeLabel = data.shipment_type === 'FBO' ? 'FBO' : data.shipment_type === 'FBS' ? 'FBS' : (data.shipment_type || '—');
    const packagingTypeLabel = packagingTypeLower === 'pallet' ? 'Паллета' : packagingTypeLower === 'коробка' || packagingTypeLower === 'box' ? 'Коробка' : (data.packaging_type || '—');
    
    // Компактные строки для отображения
    const orderNumberAndDate = `#${data.order_id} ${formattedOrderDate}`;
    const cityAndWarehouses = `${escapeHtml(data.city || '—')} - ${escapeHtml(data.warehouses || '—')}`;
    const datesRange = formattedAcceptDate !== '—' ? `${formattedAcceptDate}${data.delivery_date ? ' - ' + formatDate(data.delivery_date) : ''}` : '—';
    const shipmentInfo = `${shipmentTypeLabel !== '—' ? shipmentTypeLabel : ''}${formattedMarketplaces !== '—' ? ' / ' + formattedMarketplaces : ''}${packagingTypeLabel !== '—' ? ' / ' + packagingTypeLabel + ' ' + initialBoxes : ''}`.replace(/^[\s\/]+|[\s\/]+$/g, '') || '—';

    // isReceiverPage уже объявлена в начале функции (строка 613)
    let overlay;
    
    if (isReceiverPage) {
        // Используем существующий контейнер из receiver/index.php
        overlay = document.getElementById('receiverModal');
        if (!overlay) {
            // Если контейнера нет, создаём его
            overlay = document.createElement('div');
            overlay.id = 'receiverModal';
            overlay.className = 'receiver-modal';
            document.body.appendChild(overlay);
        }
        // ВАЖНО: очищаем предыдущий контент и устанавливаем правильные классы и стили
        overlay.innerHTML = '';
        overlay.className = 'receiver-modal receiver-modal--active';
        overlay.style.display = 'flex';
        overlay.style.position = 'fixed';
        overlay.style.top = '0';
        overlay.style.left = '0';
        overlay.style.right = '0';
        overlay.style.bottom = '0';
        overlay.style.zIndex = '2000';
    } else {
        // Для старого интерфейса создаём overlay как раньше
        overlay = document.createElement('div');
        overlay.className = 'modal-overlay active reception-modal';
    }
    
    overlay.innerHTML = `
        <div class="modal-content modal-content--compact">
            <div class="modal-header">
                <h2>Приёмка заказа</h2>
                <button class="close-button" onclick="window.closeReceptionModal()">×</button>
            </div>
            <div class="modal-body modal-body--compact">
                <div class="reception-compact-list">
                    <div class="reception-compact-item">
                        <span class="reception-compact-label">Заказ:</span>
                        <span class="reception-compact-value">${orderNumberAndDate}</span>
                    </div>
                    <div class="reception-compact-item">
                        <span class="reception-compact-label">Маршрут:</span>
                        <span class="reception-compact-value">${cityAndWarehouses}</span>
                    </div>
                    <div class="reception-compact-item">
                        <span class="reception-compact-label">Даты:</span>
                        <span class="reception-compact-value">${datesRange}</span>
                    </div>
                    <div class="reception-compact-item">
                        <span class="reception-compact-label">Клиент:</span>
                        <span class="reception-compact-value">${escapeHtml(formattedFullName)}</span>
                    </div>
                    <div class="reception-compact-item">
                        <span class="reception-compact-label">Телефон:</span>
                        <span class="reception-compact-value">${escapeHtml(formattedPhone)}</span>
                    </div>
                    <div class="reception-compact-item">
                        <span class="reception-compact-label">Тип:</span>
                        <span class="reception-compact-value">${shipmentInfo}</span>
                    </div>
                </div>

                <div class="reception-compact-section">
                    <div class="reception-compact-row">
                        <label for="boxesInput" class="reception-compact-label">${quantityLabel}:</label>
                        <input type="number" id="boxesInput" min="1" step="1" value="${initialBoxes}" class="form-control form-control--compact" style="width: 80px;" />
                    </div>
                    <div class="reception-compact-row">
                        <span class="reception-compact-label">Оплата:</span>
                        <span class="reception-compact-value" id="paymentDisplayCompact">${escapeHtml(paymentDisplayLabel)}${preferredAmount ? ': ' + preferredAmount + ' ₽' : ''}</span>
                    </div>
                    <div class="reception-compact-row" id="paymentStatusRow" style="display: none;">
                        <div id="paymentStatusText" class="payment-status-text"></div>
                        <div id="cashPaymentControls" class="payment-status-actions"></div>
                    </div>
                    <input type="hidden" id="paymentType" value="${normalizedPreferredType}">
                    <input type="hidden" id="cashPaidFlag" value="${cashPaid ? '1' : '0'}">
                    <input type="hidden" id="paymentAmount" value="${preferredAmount}">
                    <input type="hidden" id="discountPerBoxValue" value="${discountPerBox}">
                </div>

                <div class="reception-compact-section">
                    <label for="receptionPhoto" class="reception-compact-label">Фото:</label>
                    <input type="file" id="receptionPhoto" accept="image/*" capture="environment" class="form-control form-control--compact" />
                </div>

                <div class="reception-compact-section">
                    <label for="receptionComment" class="reception-compact-label">Комментарий:</label>
                    <textarea id="receptionComment" class="form-control form-control--compact" rows="3" placeholder="Добавьте комментарий к приёмке...">${safeComment}</textarea>
                </div>

                ${receptionProcessed && isConfirmed ? `
                <div class="reception-status-warning reception-status-warning--confirmed">
                    <strong>⚠️ Приёмка уже подтверждена</strong>
                    <p>Статус заказа: "Готов к отправке". Изменение результата приёмки невозможно.</p>
                </div>
                ` : ''}
                ${receptionProcessed && isRejected ? `
                <div class="reception-status-warning reception-status-warning--rejected">
                    <strong>⚠️ Приёмка была отклонена</strong>
                    <p>Статус заказа: "Отклонён". Вы можете подтвердить приёмку сейчас.</p>
                </div>
                ` : ''}
            </div>
            <div class="modal-actions">
                <button class="icon-button" id="printLabelsBtn">🖨 Распечатать ярлыки</button>
                <button class="icon-button" id="downloadLabelsBtn">📥 Скачать PDF</button>
                <button class="confirm-btn" onclick="window.submitReception(${data.order_id}, '${qrText}', 'confirm')" ${confirmDisabledInitial ? 'disabled' : ''}>✅ Подтвердить</button>
                <button class="reject-btn" onclick="window.submitReception(${data.order_id}, '${qrText}', 'reject')" ${rejectDisabledInitial ? 'disabled' : ''}>❌ Отклонить</button>
            </div>
        </div>
    `;
    
    // Добавляем overlay только если это не receiver интерфейс
    if (!isReceiverPage) {
        document.body.appendChild(overlay);
    }
    
    overlay.onclick = e => {
        if (!e.target.closest('.modal-content')) window.closeReceptionModal();
    };

    const boxesInput = document.getElementById('boxesInput');
    const printLabelsBtn = document.getElementById('printLabelsBtn');
    const downloadLabelsBtn = document.getElementById('downloadLabelsBtn');
    
    // Обработчик кнопки скачивания PDF
    if (downloadLabelsBtn) {
        downloadLabelsBtn.addEventListener('click', () => {
            try {
                const boxesValue = boxesInput ? parseInt(boxesInput.value, 10) : NaN;
                const preparedData = {
                    ...labelPrintData,
                    boxCount: Number.isFinite(boxesValue) && boxesValue > 0
                        ? boxesValue
                        : labelPrintData.boxCount
                };
                downloadLabelsPdf(preparedData);
            } catch (err) {
                console.error('Ошибка скачивания PDF:', err);
                alert('Не удалось скачать PDF: ' + (err.message || 'Неизвестная ошибка'));
            }
        });
    }
    
    // Обработчик кнопки печати
    if (printLabelsBtn) {
        printLabelsBtn.addEventListener('click', async () => {
            if (printLabelsBtn.dataset.loading === 'true') {
                return;
            }

            printLabelsBtn.dataset.loading = 'true';
            printLabelsBtn.disabled = true;
            let preparedData = labelPrintData;

            try {
                const boxesValue = boxesInput ? parseInt(boxesInput.value, 10) : NaN;
                preparedData = {
                    ...labelPrintData,
                    boxCount: Number.isFinite(boxesValue) && boxesValue > 0
                        ? boxesValue
                        : labelPrintData.boxCount
                };

                const { success, message } = await sendLabelsToPrintQueue(preparedData, { source: 'scan_qr' });

                if (success) {
                    alert(message || 'Файл отправлен в очередь печати.');
                } else {
                    const errorMessage = message || 'Не удалось отправить в печать.';
                    const shouldDownload = confirm(`${errorMessage}\n\nСкачать PDF на устройство?`);
                    if (shouldDownload) {
                        generateLabelsPdf(preparedData);
                    }
                }
            } catch (err) {
                console.error('Ошибка отправки ярлыков в печать:', err);
                const rawMessage = err && err.message ? err.message : 'Не удалось подготовить ярлыки к печати.';
                const normalizedMessage = typeof normalizePrinterError === 'function'
                    ? normalizePrinterError(rawMessage)
                    : rawMessage;
                const shouldDownload = confirm(`${normalizedMessage}\n\nСкачать PDF на устройство?`);
                if (shouldDownload) {
                    generateLabelsPdf(preparedData);
                }
            } finally {
                delete printLabelsBtn.dataset.loading;
                printLabelsBtn.disabled = false;
            }
        });
    }

    const paymentAmountDisplay = document.getElementById('paymentAmountDisplay');
    const paymentAmountField = document.getElementById('paymentAmount');
    const paymentStatus = document.getElementById('paymentStatus');
    const paymentStatusText = document.getElementById('paymentStatusText');
    const paymentStatusRow = document.getElementById('paymentStatusRow');
    const paymentDisplayCompact = document.getElementById('paymentDisplayCompact');
    const cashPaymentControls = document.getElementById('cashPaymentControls');
    const cashPaidField = document.getElementById('cashPaidFlag');
    const confirmButton = overlay.querySelector('.confirm-btn');
    const paymentFixedHint = document.getElementById('paymentFixedHint');
    const paymentTypeSelect = document.getElementById('paymentType');
    const discountValueField = document.getElementById('discountPerBoxValue');
    const cityForTariff = (data.city || '').trim();
    const warehousesForTariff = (data.reception_warehouses || data.warehouses || '').trim();
    const isCashType = normalizedPreferredType === 'cash';
    const isSbpType = normalizedPreferredType === 'sbp';
    const isDebtType = normalizedPreferredType === 'debt';
    let cashPaymentButton = null;
    let calcRequestId = 0;
    const basePaymentStatusText = paymentStatus?.textContent || '';

    if (paymentStatus && normalizedPreferredType && paymentTypeLabels[normalizedPreferredType]) {
        paymentStatus.textContent = `Предпочтительный способ оплаты: ${paymentTypeLabels[normalizedPreferredType]}.`;
    }
    if (paymentTypeSelect && normalizedPreferredType) {
        paymentTypeSelect.value = normalizedPreferredType;
    }

    function renderPaymentStatus() {
        const isDebt = normalizedPreferredType === 'debt' || paymentStatusValue === 'debt';
        const isPaid = paymentStatusValue === 'paid' || (isCashType && cashPaid);
        const typeLabel = paymentTypeLabels[normalizedPreferredType] || '—';
        const currentAmount = preferredAmount || (paymentAmountField ? paymentAmountField.value : '') || '';

        if (paymentStatusText) {
            if (isDebt) {
                const amount = currentAmount || '—';
                paymentStatusText.textContent = `${typeLabel}: ${amount} ₽`;
            } else {
                paymentStatusText.textContent = `${typeLabel} (${isPaid ? 'Оплачено' : 'Не оплачено'})`;
            }
        }

        // Обновляем компактное отображение оплаты
        if (paymentDisplayCompact) {
            if (isDebt) {
                paymentDisplayCompact.textContent = `${typeLabel}: ${currentAmount} ₽`;
            } else {
                paymentDisplayCompact.textContent = `${typeLabel}${currentAmount ? ': ' + currentAmount + ' ₽' : ''}${isPaid ? ' (Оплачено)' : ''}`;
            }
        }

        if (cashPaidField) {
            cashPaidField.value = cashPaid ? '1' : '0';
        }

        // Разрешаем подтверждение даже без оплаты - убрали блокировку по оплате
        if (confirmButton) {
            // Блокируем только если заказ уже подтверждён (isConfirmed доступна через замыкание)
            confirmButton.disabled = isConfirmed;
        }

        // Кнопка "Оплатил" не показывается для долга
        if (cashPaymentButton) {
            cashPaymentButton.disabled = isPaid || isDebt;
            cashPaymentButton.textContent = isPaid ? 'Оплачено' : 'Оплатил';
        }
    }

    // Кнопка "Оплатил" показывается только для наличных, не для долга
    if (isCashType && !isDebtTypeInitial && cashPaymentControls && paymentStatusRow) {
        paymentStatusRow.style.display = 'flex';
        cashPaymentButton = document.createElement('button');
        cashPaymentButton.type = 'button';
        cashPaymentButton.className = 'cash-payment-button cash-payment-button--compact';
        cashPaymentButton.textContent = cashPaid || paymentStatusValue === 'paid' ? 'Оплачено' : 'Оплатил';
        cashPaymentControls.appendChild(cashPaymentButton);

        cashPaymentButton.addEventListener('click', async () => {
            if (cashPaymentButton.disabled) {
                return;
            }

            cashPaymentButton.disabled = true;
            cashPaymentButton.textContent = 'Отмечаем…';

            try {
                const formData = new FormData();
                formData.append('order_id', data.order_id);
                formData.append('qr_code', qrText);
                formData.append('paid', '1');

                const response = await fetch(basePath + 'update_cash_payment_status.php', {
                    method: 'POST',
                    body: formData
                });

                const payload = await response.json();
                if (!response.ok || !payload.success) {
                    throw new Error(payload.message || `HTTP ${response.status}`);
                }

                cashPaid = true;
                paymentStatusValue = 'paid';
                renderPaymentStatus();
            } catch (err) {
                cashPaymentButton.disabled = false;
                cashPaymentButton.textContent = 'Оплатил';
                alert('Не удалось отметить оплату: ' + err.message);
            }
        });
    }

    async function refreshSbpStatusOnce() {
        if (!sbpExternalId) {
            return;
        }

        try {
            // Определяем базовый путь: более точная проверка для /receiver/
            const isReceiverPage = /\/receiver\//.test(window.location.pathname);
            const basePath = isReceiverPage ? '../' : '';
            const resp = await fetch(basePath + `get_payment_status.php?external_id=${encodeURIComponent(sbpExternalId)}`, {
                credentials: 'same-origin'
            });
            if (!resp.ok) {
                return;
            }
            const payload = await resp.json();
            const status = typeof payload.status === 'string' ? payload.status.toLowerCase() : '';
            if (status) {
                paymentStatusValue = status === 'paid' ? 'paid' : 'unpaid';
                renderPaymentStatus();
            }
        } catch (err) {
            console.warn('Не удалось обновить статус оплаты', err);
        }
    }

    renderPaymentStatus();
    if (isSbpType && !isDebtType) {
        refreshSbpStatusOnce();
    }

    async function recalcPayment() {
        if (hasNonStandardBoxes) {
            return;
        }
        if (!boxesInput || !paymentAmountDisplay || !paymentAmountField) {
            return;
        }

        const previousValue = paymentAmountField.value;
        const qty = parseInt(boxesInput.value, 10);

        if (!Number.isFinite(qty) || qty <= 0) {
            paymentAmountDisplay.textContent = '—';
            paymentAmountField.value = '';
            if (paymentStatus) {
                paymentStatus.textContent = 'Укажите корректное количество.';
            }
            return;
        }

        if (!cityForTariff || !warehousesForTariff) {
            paymentAmountDisplay.textContent = previousValue !== '' ? previousValue : '—';
            if (paymentStatus) {
                paymentStatus.textContent = 'Недостаточно данных для расчёта тарифа.';
            }
            return;
        }

        calcRequestId += 1;
        const requestToken = calcRequestId;
        if (paymentStatus) {
            paymentStatus.textContent = basePaymentStatusText;
        }
        paymentAmountDisplay.textContent = '…';

        try {
            const params = new URLSearchParams({ city: cityForTariff, warehouse: warehousesForTariff });
            const tariffRes = await fetch(basePath + `get_tariff.php?${params.toString()}`, { credentials: 'same-origin' });
            if (!tariffRes.ok) {
                throw new Error(`HTTP ${tariffRes.status}`);
            }
            const tariffData = await tariffRes.json();
            if (requestToken !== calcRequestId) {
                return;
            }
            if (!tariffData.success) {
                throw new Error(tariffData.message || 'Тариф не найден');
            }

            const basePrice = Number.parseFloat(tariffData.base_price);
            const palletPrice = Number.parseFloat(tariffData.pallet_price);
            const pricePerUnit = packagingTypeLower === 'pallet' ? palletPrice : basePrice;
            if (!Number.isFinite(pricePerUnit)) {
                throw new Error('Нет данных о тарифе для выбранной упаковки');
            }

            const discountValue = Number.parseFloat(discountValueField?.value || discountPerBox || 0) || 0;
            const effectiveUnit = Math.max(pricePerUnit - discountValue, 0);
            const total = (effectiveUnit * qty).toFixed(2);

            paymentAmountDisplay.textContent = total;
            paymentAmountField.value = total;
            // Обновляем компактное отображение оплаты
            if (paymentDisplayCompact) {
                const typeLabel = paymentTypeLabels[normalizedPreferredType] || '—';
                paymentDisplayCompact.textContent = `${typeLabel}: ${total} ₽`;
            }
            if (paymentStatus) {
                paymentStatus.textContent = basePaymentStatusText;
            }
        } catch (err) {
            if (requestToken !== calcRequestId) {
                return;
            }
            console.warn('Не удалось пересчитать оплату', err);
            paymentAmountDisplay.textContent = previousValue !== '' ? previousValue : '—';
            paymentAmountField.value = previousValue;
            // Обновляем компактное отображение оплаты
            if (paymentDisplayCompact) {
                const typeLabel = paymentTypeLabels[normalizedPreferredType] || '—';
                const amount = previousValue !== '' ? previousValue : '';
                paymentDisplayCompact.textContent = `${typeLabel}${amount ? ': ' + amount + ' ₽' : ''}`;
            }
            if (paymentStatus) {
                paymentStatus.textContent = 'Не удалось пересчитать сумму: ' + err.message;
            }
        }
    }

    if (boxesInput) {
        if (hasNonStandardBoxes) {
            if (paymentFixedHint) {
                paymentFixedHint.textContent = 'Сумма фиксирована для нестандартных коробок.';
                paymentFixedHint.style.display = 'block';
            }
            if (paymentStatus) {
                paymentStatus.textContent = paymentStatus.textContent
                    || 'Сумма фиксирована для нестандартных коробок.';
            }
        } else {
            if (paymentFixedHint) {
                paymentFixedHint.style.display = 'none';
            }
            boxesInput.addEventListener('input', recalcPayment);
            recalcPayment();
        }
    }
}


// ИСПРАВЛЕНО: функция должна быть глобальной для onclick
window.closeReceptionModal = function() {
    const isReceiverPage = /\/receiver\//.test(window.location.pathname);
    
    if (isReceiverPage) {
        // Для receiver интерфейса скрываем модальное окно
        const receiverModal = document.getElementById('receiverModal');
        if (receiverModal) {
            receiverModal.style.display = 'none';
            receiverModal.classList.remove('receiver-modal--active');
        }
    } else {
        // Для старого интерфейса удаляем overlay
        const el = document.querySelector('.modal-overlay.active');
        if (el) el.remove();
    }
};

/**
 * Отправка результата приёмки.
 * @param {number} orderId  – ID заказа
 * @param {string} qrCode   – строка из QR‑кода (например, "ORDER_123_abcdef")
 * @param {string} action   – 'confirm' или 'reject'
 */
// ИСПРАВЛЕНО: функция должна быть глобальной для onclick
window.submitReception = async function(orderId, qrCode, action) {
    const paymentTypeSelect = document.getElementById('paymentType');
    const paymentTypeRaw = paymentTypeSelect?.value?.trim() || '';
    const paymentType = normalizePaymentTypeValue(paymentTypeRaw);
    if (action === 'confirm' && !paymentType) {
        alert('Укажите способ оплаты перед подтверждением.');
        return;
    }

    // Получаем комментарий из текстового поля (может быть дополнен приёмщиком)
    const commentTextarea = document.getElementById('receptionComment');
    const commentValue = commentTextarea ? (commentTextarea.value || '').trim() : '';

    const formData = new FormData();
    formData.append('order_id', orderId);
    formData.append('qr_code', qrCode);
    formData.append('action', action); // 'confirm' или 'reject'

    formData.append('payment_type', paymentType);
    formData.append('payment', document.getElementById('paymentAmount')?.value ?? '');
    formData.append('cash_paid', document.getElementById('cashPaidFlag')?.value ?? '');
    const boxesValue = document.getElementById('boxesInput')?.value;
    if (boxesValue !== undefined) {
        formData.append('boxes', boxesValue);
    }
    const discountValue = document.getElementById('discountPerBoxValue')?.value;
    if (discountValue !== undefined) {
        formData.append('discount_per_box', discountValue);
    }
    formData.append('comment', commentValue);

    // Загружаем фотографию (одно изображение)
    const file = document.getElementById('receptionPhoto')?.files?.[0];
    if (file) {
        formData.append('photo', file);
    }

    const startTime = performance.now();
    const isReceiverPage = /\/receiver\//.test(window.location.pathname);
    
    // Логируем начало подтверждения
    if (isReceiverPage && typeof window.logReceiverEvent === 'function') {
        window.logReceiverEvent('qr', 'info', 'Начало подтверждения QR приёмки', {
            request_data: { order_id: orderId, action, payment_type: paymentType }
        }).catch(() => {});
    }
    
    try {
        // Определяем базовый путь: более точная проверка для /receiver/
        const basePath = isReceiverPage ? '../' : '';
        const response = await fetch(basePath + 'confirm_reception.php', {
            method: 'POST',
            body: formData
        });
        if (!response.ok) {
            const errorText = await response.text();
            const duration = Math.round(performance.now() - startTime);
            if (isReceiverPage && typeof window.logReceiverEvent === 'function') {
                window.logReceiverEvent('qr', 'error', `Ошибка HTTP ${response.status} при подтверждении QR приёмки`, {
                    request_data: { order_id: orderId, action, payment_type: paymentType },
                    error_stack: errorText,
                    duration_ms: duration
                }).catch(() => {});
            }
            alert(`Ошибка ${response.status}: ${errorText}`);
            return;
        }

        const result = await response.json();
        const duration = Math.round(performance.now() - startTime);
        
        if (result.success) {
            if (isReceiverPage && typeof window.logReceiverEvent === 'function') {
                window.logReceiverEvent('qr', 'success', 'QR приёмка успешно подтверждена', {
                    request_data: { order_id: orderId, action, payment_type: paymentType },
                    response_data: result,
                    order_id: orderId,
                    duration_ms: duration
                }).catch(() => {});
            }
            alert(result.message || 'Приёмка завершена.');
            window.closeReceptionModal();
        } else {
            if (isReceiverPage && typeof window.logReceiverEvent === 'function') {
                window.logReceiverEvent('qr', 'error', `Ошибка подтверждения QR приёмки: ${result.message || 'Неизвестная ошибка'}`, {
                    request_data: { order_id: orderId, action, payment_type: paymentType },
                    response_data: result,
                    duration_ms: duration
                }).catch(() => {});
            }
            alert(result.message || 'Не удалось подтвердить приёмку.');
        }
    } catch (err) {
        console.error('Ошибка отправки:', err);
        const duration = Math.round(performance.now() - startTime);
        if (isReceiverPage && typeof window.logReceiverEvent === 'function') {
            window.logReceiverEvent('qr', 'error', `Ошибка при подтверждении QR приёмки: ${err.message}`, {
                request_data: { order_id: orderId, action, payment_type: paymentType },
                error_stack: err.stack || err.toString(),
                duration_ms: duration
            }).catch(() => {});
        }
        alert('Ошибка при подтверждении приёмки.');
    }
};



function buildLabelsDocDefinition({ orderId, sender, phone, deliveryDate, boxCount, qrCode, city, warehouses, source }) {
    const safeOrderId = orderId ?? '';
    const safeSender = sender || '—';
    const safePhone = phone || '—';
    const safeDeliveryDate = deliveryDate || '—';
    const safeQr = qrCode || '';
    const safeCity = city || '—';
    const safeWarehouses = warehouses || '—';
    const normalizedCount = Number.isFinite(Number(boxCount)) ? Number(boxCount) : parseInt(boxCount, 10);
    const totalBoxes = Number.isFinite(normalizedCount) && normalizedCount > 0 ? Math.floor(normalizedCount) : 1;
    
    // Определяем букву: С для сайта (scan_qr), Р для ручной приёмки (manual_reception)
    const typeLetter = source === 'manual_reception' ? 'Р' : 'С';

    const content = [];

    for (let i = 1; i <= totalBoxes; i += 1) {
        if (i > 1) {
            content.push({ text: '', pageBreak: 'after' });
        }

        content.push({
            columns: [
                {
                    width: '*',
                    stack: [
                        { text: `№${safeOrderId}: ${safeCity} — ${safeWarehouses}`, fontSize: 22, bold: true, margin: [0, 0, 0, 2] },
                        { text: `Дата сдачи: ${safeDeliveryDate}`, fontSize: 22, margin: [0, 0, 0, 5] },
                        { text: `ИП: ${safeSender}`, fontSize: 16, margin: [0, 0, 0, 2] },
                        { text: `Телефон: ${safePhone}`, fontSize: 16, margin: [0, 0, 0, 2] },
                        { text: `Короб ${i} из ${totalBoxes} ${typeLetter}`, fontSize: 16, bold: true }
                    ]
                },
                {
                    width: 100,
                    qr: safeQr,
                    fit: 90,
                    alignment: 'right'
                }
            ],
            margin: [15, 10, 15, 10]
        });
    }

    return {
        pageSize: { width: 340, height: 212 },
        pageMargins: [0, 0, 0, 0],
        content,
        defaultStyle: {
            font: 'Roboto'
        }
    };
}

function getLabelsFileName(orderId) {
    const suffix = orderId !== undefined && orderId !== null ? String(orderId).trim() : '';
    return `labels_order_${suffix || 'order'}.pdf`;
}

function downloadLabelsPdf(details) {
    // Если source не указан, по умолчанию 'scan_qr' (сайт)
    const detailsWithSource = { source: 'scan_qr', ...details };
    const docDefinition = buildLabelsDocDefinition(detailsWithSource);
    const fileName = getLabelsFileName(details && details.orderId);
    pdfMake.createPdf(docDefinition).download(fileName);
}

// Делаем функцию глобально доступной для использования в receiver.js
window.downloadLabelsPdf = downloadLabelsPdf;

function createLabelsPdfBlob(details) {
    // Добавляем source по умолчанию, если не указан (для совместимости)
    const detailsWithSource = details && details.source ? details : { source: 'scan_qr', ...details };
    const docDefinition = buildLabelsDocDefinition(detailsWithSource || {});
    const fileName = getLabelsFileName(details && details.orderId);

    return new Promise((resolve, reject) => {
        try {
            pdfMake.createPdf(docDefinition).getBlob(blob => {
                resolve({ blob, fileName });
            });
        } catch (error) {
            reject(error);
        }
    });
}

// Функция нормализации ошибок принтера для понятных сообщений пользователю
function normalizePrinterError(message) {
    if (!message) {
        return '';
    }

    const trimmed = String(message).trim();
    const lower = trimmed.toLowerCase();

    if (lower.includes('не авторизован') || lower.includes('доступ запрещ')) {
        return 'Недостаточно прав для печати. Обратитесь к администратору.';
    }

    if (lower.includes('could not resolve host') || lower.includes('printer-host')) {
        return 'Сервер печати не настроен: указан недоступный адрес. Проверьте print_config.php.';
    }

    if (lower.includes('failed to connect') || lower.includes('connection refused') || lower.includes('timed out')) {
        return 'Не удалось связаться с сервером печати. Убедитесь, что запущен printer_server.py и открыт нужный порт.';
    }

    return trimmed;
}

async function sendLabelsToPrintQueue(details, options = {}) {
    const config = options || {};
    const source = typeof config.source === 'string' && config.source.trim() !== ''
        ? config.source.trim()
        : 'scan_qr';

    let pdfPayload;
    try {
        // Добавляем source в details для передачи в buildLabelsDocDefinition
        const detailsWithSource = { ...details, source };
        pdfPayload = await createLabelsPdfBlob(detailsWithSource);
    } catch (error) {
        const message = error && error.message ? error.message : 'Не удалось сформировать PDF для печати.';
        const normalized = typeof normalizePrinterError === 'function'
            ? normalizePrinterError(message)
            : message;
        console.error('Не удалось подготовить PDF для печати ярлыков:', error);
        return { success: false, message: normalized };
    }

    const formData = new FormData();
    formData.append('pdf', pdfPayload.blob, pdfPayload.fileName);

    const branch = typeof window !== 'undefined' ? window.currentBranch : undefined;
    let branchCode = '';
    if (branch && typeof branch === 'object' && branch.code) {
        branchCode = branch.code;
    } else if (typeof branch === 'string') {
        branchCode = branch;
    }

    if (branchCode) {
        formData.append('branch', branchCode);
    }

    if (source) {
        formData.append('source', source);
    }

    try {
        const response = await fetch('/queue_print.php', {
            method: 'POST',
            credentials: 'include',
            body: formData
        });

        let data = null;
        try {
            data = await response.json();
        } catch (parseError) {
            data = null;
        }

        if (response.ok && data && data.success) {
            return {
                success: true,
                message: data.message || 'Файл отправлен в очередь печати.'
            };
        }

        const rawMessage = data && data.message
            ? data.message
            : (!response.ok
                ? `Ошибка ${response.status}${response.statusText ? `: ${response.statusText}` : ''}`
                : 'Не удалось отправить задание в печать.');
        const normalized = typeof normalizePrinterError === 'function'
            ? normalizePrinterError(rawMessage)
            : rawMessage;

        console.warn('Сервер печати вернул ошибку для ярлыков:', rawMessage, data);

        return { success: false, message: normalized };
    } catch (error) {
        const message = error && error.message ? error.message : 'Не удалось отправить запрос на печать.';
        const normalized = typeof normalizePrinterError === 'function'
            ? normalizePrinterError(message)
            : message;
        console.error('Ошибка сети при отправке ярлыков в очередь печати:', error);
        return { success: false, message: normalized };
    }
}

// Делаем функцию глобально доступной для использования в receiver.js
window.sendLabelsToPrintQueue = sendLabelsToPrintQueue;

function generateLabelsPdf(details) {
    downloadLabelsPdf(details);
}
