/**
 * Fingerprint Collector - сбор данных браузера для идентификации злоумышленников
 * Собирает WebRTC IP (реальный IP даже через VPN), screen resolution, timezone, canvas fingerprint и другие данные
 */

(function() {
    'use strict';

    // Время начала заполнения формы
    let formStartTime = Date.now();

    /**
     * Получение WebRTC IP адресов (может показать реальный IP даже через VPN)
     */
    function getWebRTCIPs() {
        const ips = [];
        
        return new Promise((resolve) => {
            const RTCPeerConnection = window.RTCPeerConnection || 
                                     window.mozRTCPeerConnection || 
                                     window.webkitRTCPeerConnection;
            
            if (!RTCPeerConnection) {
                resolve([]);
                return;
            }

            const pc = new RTCPeerConnection({
                iceServers: [
                    { urls: 'stun:stun.l.google.com:19302' },
                    { urls: 'stun:stun1.l.google.com:19302' }
                ]
            });

            pc.createDataChannel('');

            pc.onicecandidate = function(event) {
                if (event.candidate) {
                    const candidate = event.candidate.candidate;
                    const ipMatch = candidate.match(/([0-9]{1,3}(\.[0-9]{1,3}){3}|[a-f0-9]{1,4}(:[a-f0-9]{1,4}){7})/);
                    if (ipMatch) {
                        const ip = ipMatch[1];
                        // Исключаем локальные IP
                        if (ip && !ip.startsWith('127.') && 
                            !ip.startsWith('192.168.') && 
                            !ip.startsWith('10.') && 
                            !ip.startsWith('172.16.') &&
                            !ip.startsWith('169.254.') &&
                            !ip.includes('::1') &&
                            !ip.includes('fc00:') &&
                            !ip.includes('fe80:')) {
                            if (ips.indexOf(ip) === -1) {
                                ips.push(ip);
                            }
                        }
                    }
                }
            };

            pc.createOffer().then(offer => {
                return pc.setLocalDescription(offer);
            }).catch(err => {
                console.error('WebRTC error:', err);
                resolve([]);
            });

            // Таймаут для сбора IP
            setTimeout(() => {
                pc.close();
                resolve(ips);
            }, 3000);
        });
    }

    /**
     * Получение Canvas fingerprint
     */
    function getCanvasFingerprint() {
        try {
            const canvas = document.createElement('canvas');
            canvas.width = 200;
            canvas.height = 50;
            const ctx = canvas.getContext('2d');
            
            ctx.textBaseline = 'top';
            ctx.font = '14px Arial';
            ctx.textBaseline = 'alphabetic';
            ctx.fillStyle = '#f60';
            ctx.fillRect(125, 1, 62, 20);
            ctx.fillStyle = '#069';
            ctx.fillText('Fingerprint test 🔒', 2, 15);
            ctx.fillStyle = 'rgba(102, 204, 0, 0.7)';
            ctx.fillText('Fingerprint test 🔒', 4, 17);
            
            return canvas.toDataURL();
        } catch (e) {
            return '';
        }
    }

    /**
     * Сбор всех fingerprint данных
     */
    async function collectFingerprint() {
        const fingerprint = {
            screen: {
                width: window.screen.width || 0,
                height: window.screen.height || 0,
                availWidth: window.screen.availWidth || 0,
                availHeight: window.screen.availHeight || 0,
                colorDepth: window.screen.colorDepth || 0,
                pixelDepth: window.screen.pixelDepth || 0
            },
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || '',
            language: navigator.language || '',
            languages: navigator.languages ? navigator.languages.join(',') : '',
            platform: navigator.platform || '',
            userAgent: navigator.userAgent || '',
            hardwareConcurrency: navigator.hardwareConcurrency || 0,
            deviceMemory: navigator.deviceMemory || 0,
            maxTouchPoints: navigator.maxTouchPoints || 0,
            canvas: getCanvasFingerprint(),
            webrtc_ips: [],
            timestamp: Date.now()
        };

        // Получаем WebRTC IP (асинхронно)
        try {
            fingerprint.webrtc_ips = await getWebRTCIPs();
        } catch (e) {
            console.error('WebRTC collection error:', e);
        }

        return fingerprint;
    }

    /**
     * Создание хеша от fingerprint данных (для отправки на сервер)
     */
    function createFingerprintHash(fingerprint) {
        // Создаем строку из ключевых параметров для хеширования
        const hashString = [
            fingerprint.screen.width,
            fingerprint.screen.height,
            fingerprint.timezone,
            fingerprint.language,
            fingerprint.platform,
            fingerprint.hardwareConcurrency,
            fingerprint.canvas ? fingerprint.canvas.substring(0, 100) : ''
        ].join('|');
        
        // Простое хеширование (сервер должен пересчитать с SHA256)
        return btoa(hashString).substring(0, 64);
    }

    /**
     * Инициализация сбора fingerprint для формы регистрации
     */
    function initFingerprintCollection() {
        const registerForm = document.getElementById('registerForm');
        if (!registerForm) return;

        // Собираем fingerprint при загрузке страницы
        let fingerprintData = null;
        collectFingerprint().then(fp => {
            fingerprintData = fp;
            
            // Добавляем скрытые поля для fingerprint данных
            const fingerprintInput = document.createElement('input');
            fingerprintInput.type = 'hidden';
            fingerprintInput.name = 'fingerprint_data';
            fingerprintInput.value = JSON.stringify(fp);
            registerForm.appendChild(fingerprintInput);

            // Добавляем хеш fingerprint
            const fingerprintHashInput = document.createElement('input');
            fingerprintHashInput.type = 'hidden';
            fingerprintHashInput.name = 'fingerprint_hash';
            fingerprintHashInput.value = createFingerprintHash(fp);
            registerForm.appendChild(fingerprintHashInput);
        });

        // При отправке формы добавляем время заполнения
        registerForm.addEventListener('submit', function(e) {
            const formFillTime = Date.now() - formStartTime;
            
            // Обновляем fingerprint данными о времени заполнения
            if (fingerprintData) {
                fingerprintData.form_fill_time = formFillTime;
                
                const fpInput = registerForm.querySelector('input[name="fingerprint_data"]');
                if (fpInput) {
                    fpInput.value = JSON.stringify(fingerprintData);
                }
            }

            // Добавляем время заполнения формы
            let timeInput = registerForm.querySelector('input[name="form_fill_time"]');
            if (!timeInput) {
                timeInput = document.createElement('input');
                timeInput.type = 'hidden';
                timeInput.name = 'form_fill_time';
                registerForm.appendChild(timeInput);
            }
            timeInput.value = formFillTime;
        });
    }

    // Инициализация при загрузке DOM
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFingerprintCollection);
    } else {
        initFingerprintCollection();
    }
})();
